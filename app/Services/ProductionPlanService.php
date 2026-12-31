<?php

namespace App\Services;

use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\Operation;
use App\Models\Process;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\Productivity;
use App\Models\ProductivityDetail;
use App\Models\Subprocess;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Plan de Gestión de Producción: la fecha que la programadora pone a cada proceso de un lote.
 */
class ProductionPlanService
{
    public const COMPLETE = 'complete';

    public const PARTIAL = 'partial';

    public const UNWORKED = 'unworked';

    public const HERE = 'here';

    public const PENDING_TRANSFER = 'pending_transfer';

    public const NOT_ARRIVED = 'not_arrived';

    public const AHEAD = 'ahead';

    /** Lo que la ficha marca (subprocesos y operaciones), por ficha: la misma para todos sus lotes y procesos. */
    private array $marked = [];

    /** Puestos ya consultados en esta petición, por tipo e identificador. */
    private array $found = [];

    /** Registros de trabajo escaneados ya cargados, por «lote:proceso» (ver preload). */
    private array $work = [];

    /** Ingresos al proceso ya cargados, por «lote:proceso» (ver preload). */
    private array $inputs = [];

    /** Procesos con sus anteriores y siguientes (ver line). */
    private ?Collection $line = null;

    /**
     * Fechas de la colección que ya pasaron sin que el lote terminara el proceso hasta ese día: la fecha se queda y
     * Gestión la muestra en rojo si no se trabajó nada (hay que reprogramarla) o en naranja si se trabajó una parte (solo
     * aviso). Solo en los procesos que miden productividad; en los demás no hay cómo saber si se trabajó.
     *
     * @return array<int, array{production_order_id: int, process_id: int, date: string, status: string, done: array<int, string>, missing: array<int, string>}>
     */
    public function unworkedDates(int $collection_id): array
    {
        $details = ProductionOrderDetail::with(['production_order' => ['technical_sheet' => ['product']]])
            ->where('model_type', Process::class)
            ->whereNotNull('settings->date')
            ->where('settings->date', '<', now()->format('Y-m-d'))
            // Una orden Cancelada no se programa: no hay nada que reprogramar
            ->whereHas('production_order', fn ($order) => $order
                ->where('status', '!=', ProductionOrder::CANCELLED)
                ->whereHas('technical_sheet', fn ($sheet) => $sheet->where('collection_id', $collection_id)))
            ->get();
        $processes = Process::whereIn('id', $details->pluck('model_id')->unique())->get()->keyBy('id');
        $service = app(ProductivityDetailService::class);
        // Una colección trae cientos de fechas vencidas: el trabajo, los ingresos y lo que marca cada ficha se leen una vez
        $this->preload($details->pluck('production_order_id')->unique()->values()->all(), $processes->keys()->all());
        $this->preloadMarked($details->pluck('production_order.technical_sheet_id')->filter()->unique()->values()->all());
        // Los puestos de un proceso son los mismos para todos sus lotes: se calculan una sola vez
        $workstations = [];

        return $details
            // Solo procesos que miden productividad y por los que el lote pasa según su lugar de producción
            ->filter(fn (ProductionOrderDetail $detail) => ($processes[$detail->model_id]->settings->productivity_measurement ?? null) && $detail->production_order
                && ! $service->branchError($detail->production_order, $processes[$detail->model_id]))
            ->map(function (ProductionOrderDetail $detail) use ($processes, &$workstations) {
                $process = $processes[$detail->model_id];
                $workstations[$process->id] ??= app(ProductivityDetailService::class)->workstations($process);

                return array_merge([
                    'production_order_id' => $detail->production_order_id,
                    'process_id' => $detail->model_id,
                    'date' => $detail->settings->date,
                    // Para el botón Reprogramar: la referencia con su lote, su código para buscarla y el proceso
                    'process' => $process->name,
                    'code' => $detail->production_order->technical_sheet?->product?->code,
                    'reference' => collect([$detail->production_order->technical_sheet?->product?->code, $detail->production_order->cut])->filter()->implode('-'),
                ], $this->progress($detail->production_order, $process, $detail->settings->date, $workstations[$process->id], true));
            })
            // Trabajada después de su fecha: ya no hay nada que reprogramar
            ->reject(fn ($item) => $item['status'] === self::COMPLETE
                || ($item['status'] === self::UNWORKED && $this->workedInProcess($item['production_order_id'], $item['process_id'])))
            ->values()
            ->all();
    }

    /**
     * ¿El lote ya se trabajó en el proceso? Con un registro de trabajo iniciado (completo o a medias) o con un ingreso aprobado al
     * proceso en la trazabilidad (lo migrado del Country, donde solo Corte y Confección traían productividad). Con trabajo hecho,
     * su fecha ya no se cambia.
     */
    public function workedInProcess(int $production_order_id, int $process_id): bool
    {
        return $this->workOf($production_order_id, $process_id)->isNotEmpty()
            || $this->inputsOf($production_order_id, $process_id)->contains(fn (MovementDetail $input) => $input->status === MovementDetail::APPROVED);
    }

    /**
     * Carga de una vez el trabajo y los ingresos de esos lotes en esos procesos: quien recorre muchos lotes (las fechas
     * vencidas de una colección) no consulta por cada uno. Lo que no se cargó aquí se consulta al pedirlo.
     *
     * @param  array<int, int>  $production_order_ids
     * @param  array<int, int>  $process_ids
     */
    protected function preload(array $production_order_ids, array $process_ids): void
    {
        foreach ($production_order_ids as $production_order_id) {
            foreach ($process_ids as $process_id) {
                $this->work["$production_order_id:$process_id"] = collect();
                $this->inputs["$production_order_id:$process_id"] = collect();
            }
        }

        ProductivityDetail::with(['productivity', 'produced_quantities'])
            ->whereIntegerInRaw('production_order_id', $production_order_ids)
            ->whereNotNull('settings->scanned_at')
            ->whereHas('productivity', fn ($shift) => $shift->where('model_type', Process::class)->whereIn('model_id', $process_ids))
            ->get()
            ->each(fn (ProductivityDetail $row) => $this->work["{$row->production_order_id}:{$row->productivity->model_id}"]->push($row));

        Movement::with(['production_order_detail', 'movement_details_input' => ['movement_detail_quantities']])
            ->where('model_type', Process::class)
            ->whereIn('model_id', $process_ids)
            ->whereHas('production_order_detail', fn ($detail) => $detail->whereIntegerInRaw('production_order_id', $production_order_ids))
            ->get()
            ->each(fn (Movement $movement) => $movement->movement_details_input
                ->each(fn (MovementDetail $input) => $this->inputs["{$movement->production_order_detail->production_order_id}:{$movement->model_id}"]->push($input)));
    }

    /**
     * Carga de una vez lo que marca cada ficha (subprocesos y operaciones), como lo arma markedInSheet.
     *
     * @param  array<int, int>  $technical_sheet_ids
     */
    protected function preloadMarked(array $technical_sheet_ids): void
    {
        $marked = TechnicalSheetDetail::whereIntegerInRaw('technical_sheet_id', $technical_sheet_ids)
            ->whereIn('model_type', [Subprocess::class, Operation::class])
            ->get(['technical_sheet_id', 'model_type', 'model_id'])
            ->groupBy('technical_sheet_id');

        foreach ($technical_sheet_ids as $technical_sheet_id) {
            $this->marked[$technical_sheet_id] ??= ($marked[$technical_sheet_id] ?? collect())->map(fn ($detail) => $detail->model_type.':'.$detail->model_id)->values();
        }
    }

    /**
     * Registros de trabajo escaneados del lote en los turnos del proceso, con su turno.
     *
     * @return Collection<int, ProductivityDetail>
     */
    protected function workOf(int $production_order_id, int $process_id): Collection
    {
        return $this->work["$production_order_id:$process_id"] ?? ProductivityDetail::with(['productivity', 'produced_quantities'])
            ->where('production_order_id', $production_order_id)
            ->whereNotNull('settings->scanned_at')
            ->whereHas('productivity', fn ($shift) => $shift->where('model_type', Process::class)->where('model_id', $process_id))
            ->get();
    }

    /**
     * Ingresos del lote al proceso (detalles de sus movimientos hacia el proceso, en cualquier estado).
     *
     * @return Collection<int, MovementDetail>
     */
    protected function inputsOf(int $production_order_id, int $process_id): Collection
    {
        return $this->inputs["$production_order_id:$process_id"] ?? Movement::with(['movement_details_input' => ['movement_detail_quantities']])
            ->where('model_type', Process::class)
            ->where('model_id', $process_id)
            ->whereHas('production_order_detail', fn ($detail) => $detail->where('production_order_id', $production_order_id))
            ->get()
            ->flatMap(fn (Movement $movement) => $movement->movement_details_input)
            ->values();
    }

    /**
     * Procesos donde cada lote de la colección ya tiene trabajo (registros de trabajo o ingresos aprobados en la trazabilidad):
     * la pantalla bloquea su fecha.
     *
     * @return array<int, array{production_order_id: int, process_id: int}>
     */
    public function workedProcesses(int $collection_id): array
    {
        $scanned = ProductivityDetail::with('productivity')
            ->whereNotNull('settings->scanned_at')
            ->whereHas('productivity', fn ($shift) => $shift->where('model_type', Process::class))
            ->whereHas('production_order.technical_sheet', fn ($sheet) => $sheet->where('collection_id', $collection_id))
            ->get()
            ->map(fn (ProductivityDetail $detail) => ['production_order_id' => $detail->production_order_id, 'process_id' => $detail->productivity->model_id]);

        $entered = Movement::with('production_order_detail')
            ->where('model_type', Process::class)
            ->whereHas('movement_details_input', fn ($input) => $input->where('status', MovementDetail::APPROVED))
            ->whereHas('production_order_detail.production_order.technical_sheet', fn ($sheet) => $sheet->where('collection_id', $collection_id))
            ->get()
            ->map(fn (Movement $movement) => ['production_order_id' => $movement->production_order_detail->production_order_id, 'process_id' => $movement->model_id]);

        return $scanned->concat($entered)
            ->unique(fn ($item) => $item['production_order_id'].':'.$item['process_id'])
            ->values()
            ->all();
    }

    /**
     * Avance del lote en el proceso hasta esa fecha: completo si terminó en todos los puestos de su ruta, parcial si
     * trabajó en alguno, sin trabajar si no se escaneó nada. Un puesto cuenta como hecho con un registro finalizado.
     * Donde cualquier puesto trabaja la referencia (settings.any_workstation) los puestos se reparten el lote: completo
     * si entre todos ya hicieron lo recibido, sin exigir un registro en cada uno; lo que falta son unidades.
     *
     * @return array{status: string, done: array<int, string>, missing: array<int, string>}
     */
    public function progress(ProductionOrder $production_order, Process $process, string $date, ?Collection $workstations = null, bool $only_pending = false): array
    {
        $service = app(ProductivityDetailService::class);
        $rows = $this->workOf($production_order->id, $process->id)
            ->filter(fn (ProductivityDetail $row) => $row->productivity->date->format('Y-m-d') <= $date)
            ->values();

        // Trabajo registrado en el proceso mismo y no en sus puestos (lo migrado del Siver, que no tenía subprocesos): se trabajó completo
        $whole = $rows->contains(fn ($row) => $row->end && $row->model_type === Process::class && $row->model_id === $process->id);

        // Sin registros de trabajo pero con ingreso al proceso hasta esa fecha (lo migrado sin turno): ya se trabajó
        $entered = $rows->isEmpty() && $this->inputsOf($production_order->id, $process->id)
            ->contains(fn (MovementDetail $input) => $input->created_at && $input->created_at->format('Y-m-d') <= $date);
        $whole = $whole || $entered;

        // Quien solo busca lo pendiente descarta lo completo: no necesita calcular la ruta de puestos
        if ($only_pending && $whole) {
            return ['status' => self::COMPLETE, 'done' => [], 'missing' => []];
        }

        if (! $whole && ($process->settings->any_workstation ?? false)) {
            $received = (int) $this->inputsOf($production_order->id, $process->id)
                ->filter(fn (MovementDetail $input) => $input->status === MovementDetail::APPROVED)
                ->sum(fn (MovementDetail $input) => $input->movement_detail_quantities->sum('quantity'));
            $left = max($received - (int) $rows->sum(fn (ProductivityDetail $row) => array_sum($row->producedMap() ?? [])), 0);

            return [
                'status' => $rows->isEmpty() ? self::UNWORKED : ($received > 0 && $left === 0 ? self::COMPLETE : self::PARTIAL),
                'done' => ($workstations ?? $service->workstations($process))
                    ->filter(fn ($item) => $rows->contains(fn ($row) => $row->model_type === $item['model_type'] && $row->model_id === $item['model_id']))
                    ->pluck('name')->values()->all(),
                'missing' => $left > 0 ? [$left === 1 ? '1 unidad' : "{$left} unidades"] : [],
            ];
        }

        $marked = $this->marked[$production_order->technical_sheet_id] ??= $service->markedInSheet($production_order);
        $route = ($workstations ?? $service->workstations($process))
            ->filter(fn ($item) => $service->routeStep($production_order, $this->found[$item['model_type']][$item['model_id']] ??= $item['model_type']::find($item['model_id']), $process, $marked));
        [$done, $missing] = $route->partition(fn ($item) => $rows->contains(fn ($row) => $row->end && $row->model_type === $item['model_type'] && $row->model_id === $item['model_id']));

        return [
            'status' => $rows->isEmpty() && ! $entered ? self::UNWORKED : ($whole || $missing->isEmpty() ? self::COMPLETE : self::PARTIAL),
            'done' => ($whole ? $route : $done)->pluck('name')->values()->all(),
            'missing' => ($whole ? collect() : $missing)->pluck('name')->values()->all(),
        ];
    }

    /**
     * Mensaje si no se puede poner esa fecha al proceso: no puede haber pasado y, si es hoy, el turno de hoy del proceso no
     * puede haber terminado (antes del turno o durante él sí se programa para hoy).
     */
    public function dateError(Process $process, string $date): ?string
    {
        $today = now()->format('Y-m-d');

        if ($date < $today) {
            return 'La fecha ya pasó: programa para hoy o después.';
        }

        $shifts = Productivity::where('model_type', Process::class)
            ->where('model_id', $process->id)
            ->whereDate('date', $today)
            ->get();

        if ($date === $today && $shifts->isNotEmpty() && $shifts->every(fn (Productivity $shift) => $shift->endsAt()->lte(now()))) {
            return "El turno de hoy de {$process->name} ya terminó: programa para mañana o después.";
        }

        return null;
    }

    /**
     * Lotes que Gestión tenía planeados para el proceso en esa fecha en un momento dado (el fin del turno). La fecha de
     * hoy puede ser otra: la que tenía entonces sale de la auditoría del registro del proceso.
     */
    public function plannedOrders(Process $process, string $date, Carbon $at): Collection
    {
        return ProductionOrderDetail::with(['production_order' => ['technical_sheet' => ['product']]])
            ->where('model_type', Process::class)
            ->where('model_id', $process->id)
            // Solo lotes que pasan por el proceso según su lugar de producción
            ->whereHas('production_order', fn ($order) => $order->whereNotIn('production_place', app(ProductivityDetailService::class)->excludedPlaces($process)))
            ->where(fn ($query) => $query
                ->where('settings->date', $date)
                ->orWhereHas('audits', fn ($audit) => $audit->where(fn ($values) => $values
                    ->where('old_values', 'like', "%{$date}%")
                    ->orWhere('new_values', 'like', "%{$date}%"))))
            ->get()
            ->filter(fn (ProductionOrderDetail $detail) => $this->dateAt($detail, $at) === $date)
            ->pluck('production_order')
            ->filter()
            ->values();
    }

    /**
     * Fecha que tenía el registro del proceso en ese momento: la de antes del primer cambio posterior, o la actual si no
     * cambió después. Si se creó después, no tenía.
     */
    protected function dateAt(ProductionOrderDetail $detail, Carbon $at): ?string
    {
        $audit = $detail->audits()->where('created_at', '>', $at)->orderBy('created_at')->orderBy('id')->first();

        if (! $audit) {
            return $detail->settings->date ?? null;
        }

        $settings = $audit->old_values['settings'] ?? null;
        $settings = is_string($settings) ? json_decode($settings, true) : (array) $settings;

        return $settings['date'] ?? null;
    }

    /**
     * Lotes de la colección listos para programar, por proceso de Gestión (en el orden de sus columnas). En cada proceso:
     * está En revisión o Aprobado en la ficha y aún no tiene fecha; después del primero (Corte), además ya le llegaron
     * unidades (un ingreso aprobado al proceso).
     *
     * @return array<int, array{process_id: int, process: string, references: array<int, array{production_order_id: int, reference: string, code: ?string}>}>
     */
    public function readyReferences(int $collection_id): array
    {
        return Process::where('settings->in_production_order', true)
            ->get()
            ->map(fn (Process $process) => [
                'process_id' => $process->id,
                'process' => $process->name,
                'references' => ProductionOrder::with(['technical_sheet' => ['product']])
                    ->where('status', '!=', ProductionOrder::CANCELLED)
                    // Solo lotes que pasan por el proceso según su lugar de producción (rama de satélite o de la empresa)
                    ->whereNotIn('production_place', app(ProductivityDetailService::class)->excludedPlaces($process))
                    ->whereHas('technical_sheet', fn ($sheet) => $sheet
                        ->where('collection_id', $collection_id)
                        ->where('status', '!=', TechnicalSheet::PENDING)
                        ->whereHas('technical_sheet_details', fn ($detail) => $detail
                            ->where('model_type', Process::class)
                            ->where('model_id', $process->id)
                            ->whereIn('status', [TechnicalSheetDetail::REVIEW, TechnicalSheetDetail::APPROVED])))
                    ->whereDoesntHave('production_order_details', fn ($detail) => $detail
                        ->where('model_type', Process::class)
                        ->where('model_id', $process->id)
                        ->whereNotNull('settings->date'))
                    ->when(! $process->isFirst(), fn ($query) => $query
                        ->whereHas('production_order_details_product', fn ($detail) => $detail
                            ->whereHas('movements', fn ($movement) => $movement
                                ->where('model_type', Process::class)
                                ->where('model_id', $process->id)
                                ->whereHas('movement_details_input', fn ($input) => $input->where('status', MovementDetail::APPROVED)))))
                    ->get()
                    ->map(fn (ProductionOrder $production_order) => [
                        'production_order_id' => $production_order->id,
                        'reference' => collect([$production_order->technical_sheet?->product?->code, $production_order->cut])->filter()->implode('-'),
                        'code' => $production_order->technical_sheet?->product?->code,
                    ])
                    ->sortBy('reference')
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Unidades de esos lotes en cada proceso según la trazabilidad: lo que queda (ingresos aprobados menos lo que salió, aprobado o
     * pendiente), lo que está por aceptar y lo recibido (ingresos aprobados, aunque ya haya salido todo).
     *
     * @param  array<int, int>  $production_order_ids
     * @return array<int, array{stock: array<int, int>, pending: array<int, int>, received: array<int, int>}>
     */
    public function unitsByProcess(array $production_order_ids): array
    {
        $units = [];
        $sum = fn (Collection $details) => (int) $details->sum(fn (MovementDetail $detail) => $detail->movement_detail_quantities->sum('quantity'));

        Movement::with(['production_order_detail', 'movement_details_input' => ['movement_detail_quantities'], 'movement_details_output' => ['movement_detail_quantities']])
            ->where('model_type', Process::class)
            ->whereHas('production_order_detail', fn ($detail) => $detail->whereIntegerInRaw('production_order_id', $production_order_ids))
            ->get()
            ->each(function (Movement $movement) use (&$units, $sum) {
                $lot = (int) $movement->production_order_detail->production_order_id;
                $process_id = (int) $movement->model_id;
                $received = $sum($movement->movement_details_input->where('status', MovementDetail::APPROVED));
                $sent = $sum($movement->movement_details_output->whereIn('status', [MovementDetail::APPROVED, MovementDetail::PENDING]));

                $units[$lot] ??= ['stock' => [], 'pending' => [], 'received' => []];
                $units[$lot]['received'][$process_id] = ($units[$lot]['received'][$process_id] ?? 0) + $received;
                $units[$lot]['stock'][$process_id] = ($units[$lot]['stock'][$process_id] ?? 0) + $received - $sent;
                $units[$lot]['pending'][$process_id] = ($units[$lot]['pending'][$process_id] ?? 0) + $sum($movement->movement_details_input->where('status', MovementDetail::PENDING));
            });

        return $units;
    }

    /**
     * Dónde está el lote respecto a un proceso: HERE si ya le llegaron unidades; PENDING_TRANSFER si le enviaron un traslado que
     * todavía no acepta; NOT_ARRIVED si sus unidades siguen en procesos anteriores (o el lote no ha empezado); AHEAD si todas sus
     * unidades ya están en procesos posteriores (el lote pasó de largo). `processes` trae los nombres de los procesos donde están.
     * En el primer proceso las unidades nacen ahí y nunca es AHEAD; tampoco si al lote aún le faltan unidades de su curva por
     * entrar a la línea.
     *
     * @param  array{stock: array<int, int>, pending: array<int, int>, received: array<int, int>}|null  $units
     * @return array{status: string, processes: array<int, string>}
     */
    public function standing(ProductionOrder $production_order, Process $process, ?array $units = null): array
    {
        $units ??= $this->unitsByProcess([$production_order->id])[$production_order->id] ?? ['stock' => [], 'pending' => [], 'received' => []];
        $stock = array_filter($units['stock'], fn (int $quantity) => $quantity > 0);
        $pending = array_filter($units['pending'], fn (int $quantity) => $quantity > 0);
        $names = fn (array $ids) => array_values(array_map(fn (int $id) => $this->line()->get($id)?->name ?? 'otro proceso', $ids));

        if (($units['received'][$process->id] ?? 0) > 0 || isset($stock[$process->id])) {
            return ['status' => self::HERE, 'processes' => []];
        }

        if (isset($pending[$process->id])) {
            return ['status' => self::PENDING_TRANSFER, 'processes' => []];
        }

        $holding = array_keys($stock + $pending);
        $behind = array_values(array_intersect($holding, $this->reach($process, 'before_processes')));

        if ($behind) {
            return ['status' => self::NOT_ARRIVED, 'processes' => $names($behind)];
        }

        $after = $this->reach($process, 'after_processes');
        $elsewhere = array_values(array_diff($holding, $after));

        if ($stock && ! $elsewhere && ! $process->isFirst() && array_sum($stock) >= app(ProductivityDetailService::class)->lotUnits($production_order)) {
            return ['status' => self::AHEAD, 'processes' => $names(array_keys($stock))];
        }

        return ['status' => self::NOT_ARRIVED, 'processes' => $names($elsewhere)];
    }

    /**
     * Los procesos con sus anteriores y siguientes, cargados una vez por petición.
     *
     * @return Collection<int, Process>
     */
    private function line(): Collection
    {
        return $this->line ??= Process::with(['before_processes', 'after_processes'])->get()->keyBy('id');
    }

    /**
     * Ids de todos los procesos que van antes (before_processes) o después (after_processes) de uno en la línea, por cualquier rama.
     *
     * @return array<int, int>
     */
    private function reach(Process $process, string $relation): array
    {
        $found = [];
        $queue = [$process->id];

        while ($queue) {
            foreach ($this->line()->get(array_shift($queue))?->{$relation} ?? [] as $next) {
                if (! isset($found[$next->id]) && $next->id !== $process->id) {
                    $found[$next->id] = true;
                    $queue[] = $next->id;
                }
            }
        }

        return array_keys($found);
    }
}
