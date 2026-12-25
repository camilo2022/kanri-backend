<?php

namespace App\Services;

use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\Process;
use App\Models\ProductionOrderDetail;
use Closure;
use Illuminate\Support\Collection;

/**
 * Filas del reporte de inventario (settings.service de su reporte apunta a esta clase): una fila por movimiento (referencia, destino y proceso) que todavía tiene
 * unidades, los mismos de la lista de Movimientos con «Solo con inventario», con el mismo formato de filas que el de trazabilidad: fecha del último
 * ingreso, curva (lo recibido), lo despachado, el inventario y las tallas que quedan, con el color del proceso en pastel. Sin filas de detalle: el recorrido
 * de cada lote por los procesos está en el reporte de trazabilidad. Se muestran los procesos elegidos (sin elegir, todos los del usuario) y solo los que el
 * usuario tiene asignados, igual que la lista de Movimientos.
 *
 * Lo recibido son los ingresos aprobados del proceso; lo despachado, las salidas aprobadas y pendientes (como en Movimientos).
 * Cada fila es ['values' => [clave => valor], 'style' => estilo de la fila, 'level' => agrupación en Excel, 'model' => destino];
 * values.sizes trae las tallas [size_id => unidades]. ReportController la proyecta a las columnas que eligió el usuario.
 */
class InventoryReportService
{
    /**
     * Columnas que calcula el servicio (values de cada fila); las demás se leen del destino por su data_key.
     */
    public const COLUMNS = ['reference', 'date', 'process', 'curve', 'received', 'dispatched', 'result', 'status'];

    /**
     * Filas del reporte y total de lotes. Con $page solo arma los lotes de esa página (en pantalla); sin ella, todos (Excel).
     * $filters trae solo los filtros que calcula el servicio (fecha del movimiento y procesos a mostrar); los demás llegan
     * en $scope, que los aplica por su data_key sobre los destinos (production_order_details).
     *
     * @return array{rows: array, lots: int}
     */
    public function rows(array $filters, ?int $page = null, int $per_page = 50, ?Closure $scope = null): array
    {
        $own_ids = auth()->user()?->processes()->pluck('subitems.id');
        $process_ids = $filters[Process::class] ?? null;
        $processes = Process::when($process_ids, fn ($query) => $query->whereIn('id', $process_ids))
            ->when($own_ids !== null, fn ($query) => $query->whereIn('id', $own_ids))
            ->orderBy('id')
            ->get();
        $from = data_get($filters, 'date.from');
        $to = data_get($filters, 'date.to');
        // toBase: solo los ids, sin armar un modelo por destino
        $allowed = $scope ? $scope(ProductionOrderDetail::query())->toBase()->pluck('id') : null;

        $movements = Movement::withStock()->with([
            'movement_details_input' => fn ($query) => $query->whereIn('status', [MovementDetail::APPROVED, MovementDetail::PENDING])->with('movement_detail_quantities'),
            'movement_details_output' => fn ($query) => $query->whereIn('status', [MovementDetail::APPROVED, MovementDetail::PENDING])->with('movement_detail_quantities'),
        ])
            ->where('model_type', Process::class)
            ->whereIn('model_id', $processes->modelKeys())
            // whereIntegerInRaw: los destinos permitidos pueden ser más de los 65.535 valores que admite una consulta preparada
            ->when($allowed !== null, fn ($query) => $query->whereIntegerInRaw('production_order_detail_id', $allowed))
            ->get()
            ->filter(fn (Movement $movement) => $movement->movement_details_input->isNotEmpty() || $movement->movement_details_output->isNotEmpty())
            ->groupBy('production_order_detail_id');

        $pods = ProductionOrderDetail::with(['production_order' => ['technical_sheet' => ['product', 'color']], 'model' => ['trademark', 'subcategory' => ['category']]])
            ->whereIntegerInRaw('id', $movements->keys())
            ->get()
            ->filter(fn (ProductionOrderDetail $pod) => $this->inRange($movements->get($pod->id), $from, $to))
            ->sortBy(fn (ProductionOrderDetail $pod) => collect([data_get($pod, 'model.code'), data_get($pod, 'production_order.cut'), $pod->destination])->filter()->implode('-'))
            ->values();

        $lots = $pods->count();

        if ($page) {
            $pods = $pods->forPage($page, $per_page)->values();
        }

        $rows = [];

        foreach ($pods as $pod) {
            array_push($rows, ...$this->destinationRows($pod, $movements->get($pod->id)));
        }

        return ['rows' => $rows, 'lots' => $lots];
    }

    /**
     * Filtro de fechas: el destino entra si algún movimiento del proceso cae en el rango.
     */
    protected function inRange(Collection $movements, mixed $from, mixed $to): bool
    {
        if (! $from && ! $to) {
            return true;
        }

        return $movements->flatMap(fn (Movement $movement) => $movement->movement_details_input->merge($movement->movement_details_output))
            ->contains(function (MovementDetail $detail) use ($from, $to) {
                $day = $detail->updated_at?->format('Y-m-d');

                return $day && (! $from || $day >= $from) && (! $to || $day <= $to);
            });
    }

    /**
     * Unidades por talla de un detalle de movimiento.
     *
     * @return array<int, int>
     */
    protected function bySize(MovementDetail $detail): array
    {
        return $detail->movement_detail_quantities
            ->whereNotNull('size_id')
            ->groupBy('size_id')
            ->map(fn ($quantities) => (int) $quantities->sum('quantity'))
            ->all();
    }

    protected function destinationRows(ProductionOrderDetail $pod, Collection $movements): array
    {
        $order = $pod->production_order;
        $base = ['reference' => collect([data_get($pod, 'model.code'), data_get($order, 'cut')])->filter()->implode('-')];
        $rows = [];

        foreach ($movements->sortBy('model_id') as $movement) {
            $process = $movement->model;
            $sent = [];
            $returned = [];
            $date = null;

            foreach ($movement->movement_details_input->where('status', MovementDetail::APPROVED) as $detail) {
                $date = max($date, $detail->updated_at?->format('Y-m-d'));

                foreach ($this->bySize($detail) as $size_id => $units) {
                    $sent[$size_id] = ($sent[$size_id] ?? 0) + $units;
                }
            }

            foreach ($movement->movement_details_output as $detail) {
                foreach ($this->bySize($detail) as $size_id => $units) {
                    $returned[$size_id] = ($returned[$size_id] ?? 0) + $units;
                }
            }

            $sizes = [];

            foreach ($sent as $size_id => $units) {
                $sizes[$size_id] = max(0, $units - ($returned[$size_id] ?? 0));
            }

            $received = array_sum($sent);
            $dispatched = array_sum($returned);
            $result = max(0, $received - $dispatched);

            $rows[] = [
                'values' => array_merge($base, [
                    'date' => $date,
                    'process' => $process->name,
                    'curve' => $received,
                    'received' => $received,
                    'dispatched' => $dispatched,
                    'result' => $result,
                    'sizes' => $sizes,
                    'status' => $result > 0 ? ($process->isHolding() ? $process->name : 'EN PROCESO') : 'COMPLETADO',
                ]),
                'style' => TraceabilityReportService::pastel(data_get($process->settings, 'color')),
                'level' => 0,
                'model' => $pod,
            ];
        }

        return $rows;
    }
}
