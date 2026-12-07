<?php

namespace App\Services;

use App\Models\Piece;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\ProductionOrderDetailQuantities;
use App\Models\ProductivityDetail;
use App\Models\Size;
use App\Models\Supply;
use Illuminate\Database\UniqueConstraintViolationException;

class ProductionOrderCurveService
{
    /**
     * Unidades máximas por talla en un destino. La columna admite 4.294.967.295, pero el máximo real guardado es 1.007.
     */
    public const MAX_QUANTITY = 100000;

    /**
     * Errores de una curva por talla ([{size_id, quantity}, ...]) antes de guardarla: debe ser una lista; cada talla con un
     * `size_id` entero (y que sea una talla, también las desactivadas) y una `quantity` entera de 0 a MAX_QUANTITY; sin
     * tallas repetidas. Con `$check_existence = false` no revisa que la talla exista (lo hace quien llama).
     *
     * @return array<int, string>
     */
    public function sizeErrors(mixed $sizes, bool $check_existence = true): array
    {
        if (! is_array($sizes)) {
            return ['La curva por talla debe ser una lista.'];
        }

        $errors = [];
        $ids = [];

        foreach ($sizes as $size) {
            if (! is_array($size)) {
                $errors[] = 'Cada talla debe traer su identificador y su cantidad.';

                continue;
            }

            $size_id = filter_var($size['size_id'] ?? null, FILTER_VALIDATE_INT);

            if ($size_id === false || $size_id < 1) {
                $errors[] = 'La talla no es válida.';
            } else {
                $ids[] = $size_id;
            }

            $quantity = filter_var($size['quantity'] ?? null, FILTER_VALIDATE_INT);

            if ($quantity === false || $quantity < 0 || $quantity > self::MAX_QUANTITY) {
                $errors[] = 'La cantidad debe ser un número entero de 0 a '.number_format(self::MAX_QUANTITY, 0, ',', '.').'.';
            }
        }

        $unique_ids = array_values(array_unique($ids));

        if (count($ids) !== count($unique_ids)) {
            $errors[] = 'Hay tallas repetidas.';
        }

        if ($check_existence && $unique_ids && Size::withTrashed()->whereIn('id', $unique_ids)->count() !== count($unique_ids)) {
            $errors[] = 'Hay tallas que no existen.';
        }

        return array_values(array_unique($errors));
    }
    /**
     * Lotes de los que ya no se puede reasignar curva: tienen movimientos o están en una programación de productividad,
     * así que sus unidades ya entraron a trazabilidad o están reservadas para trabajarse.
     *
     * @return array<int, int>
     */
    public function startedOrderIds(): array
    {
        return ProductionOrderDetail::whereHas('movements')->pluck('production_order_id')
            ->merge(ProductivityDetail::query()->pluck('production_order_id'))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * De los lotes dados, los que ya se empezaron a trabajar (mismo criterio de startedOrderIds, sin leer toda la tabla).
     *
     * @param  array<int, mixed>  $ids
     * @return array<int, int>
     */
    public function startedAmong(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($ids, 'is_numeric'))));

        if (! $ids) {
            return [];
        }

        return ProductionOrderDetail::whereIn('production_order_id', $ids)->whereHas('movements')->pluck('production_order_id')
            ->merge(ProductivityDetail::whereIn('production_order_id', $ids)->pluck('production_order_id'))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Si el error es el índice único de (ficha, corte): dos personas crearon a la vez el mismo lote de una referencia.
     */
    public function isCutConflict(\Throwable $e): bool
    {
        return $e instanceof UniqueConstraintViolationException
            && str_contains($e->getMessage(), 'production_orders_technical_sheet_id_cut_unique');
    }

    /**
     * Si el lote ya se empezó a trabajar (mismo criterio de startedOrderIds, para una sola orden).
     */
    public function isStarted(int $production_order_id): bool
    {
        return ProductionOrderDetail::where('production_order_id', $production_order_id)->whereHas('movements')->exists()
            || ProductivityDetail::where('production_order_id', $production_order_id)->exists();
    }

    /**
     * Lo que una edición no puede hacer en un lote ya empezado: cambiar su estado, su curva (producto, destino o unidades
     * por talla de cada destino; también agregar un destino) o recibir curva reasignada de otras órdenes.
     *
     * @return array<int, array{field: string, destination: ?string, message: string}>
     */
    public function startedChanges(ProductionOrder $production_order, ?string $status, array $details, bool $reassigns, ?string $cut = null): array
    {
        $changes = [];

        if ($cut !== null && mb_strtoupper(trim($cut), 'UTF-8') !== $production_order->cut) {
            $changes[] = ['field' => 'cut', 'destination' => null, 'message' => 'No se puede cambiar el corte: el lote ya se empezó a trabajar.'];
        }

        if ($status !== null && $status !== $production_order->status) {
            $changes[] = ['field' => 'status', 'destination' => null, 'message' => 'No se puede cambiar el estado: el lote ya se empezó a trabajar.'];
        }

        $saved = ProductionOrderDetail::with('production_order_detail_quantities')
            ->where('production_order_id', $production_order->id)
            ->where('model_type', Product::class)
            ->get()
            ->mapWithKeys(fn ($detail) => [(string) $detail->destination => [
                'model_id' => (int) $detail->model_id,
                'sizes' => $this->sizesByQuantity($detail->production_order_detail_quantities->map(fn ($row) => ['size_id' => $row->size_id, 'quantity' => $row->quantity])->all()),
            ]]);

        foreach ($details as $detail) {
            if (! is_array($detail) || ($detail['model_type'] ?? null) !== Product::class) {
                continue;
            }

            $destination = (string) ($detail['destination'] ?? '');
            $sizes = $this->sizesByQuantity($detail['sizes'] ?? []);
            $stored = $saved->get($destination);

            $changed = $stored === null
                ? $sizes !== []
                : $stored['sizes'] !== $sizes || ($sizes !== [] && $stored['model_id'] !== (int) ($detail['model_id'] ?? 0));

            if ($changed) {
                $changes[] = ['field' => 'curve', 'destination' => $destination, 'message' => 'No se puede cambiar la curva: el lote ya se empezó a trabajar.'];
            }
        }

        if ($reassigns) {
            $changes[] = ['field' => 'reassign', 'destination' => null, 'message' => 'No se puede reasignar curva a un lote que ya se empezó a trabajar.'];
        }

        return $changes;
    }

    /**
     * Unidades por talla con cantidad, ordenadas por talla: [size_id => cantidad].
     */
    protected function sizesByQuantity(mixed $sizes): array
    {
        $by_size = collect(is_array($sizes) ? $sizes : [])
            ->filter(fn ($size) => is_array($size))
            ->mapWithKeys(fn ($size) => [(int) ($size['size_id'] ?? 0) => (int) ($size['quantity'] ?? 0)])
            ->filter(fn ($quantity) => $quantity > 0)
            ->all();

        ksort($by_size);

        return $by_size;
    }

    /**
     * Lo que una edición de la orden quitaría frente a lo guardado: destinos cuya curva queda en 0 (o no llega) y piezas o
     * rollos que ya no llegan con cantidad. La tela (cantidades por talla), los procesos y la reasignación no cuentan.
     *
     * @return array{zero_products: array<int, int>, delete: array<int, int>}
     */
    public function removedDetails(int $production_order_id, array $details): array
    {
        $kept = collect($details)->filter(function ($detail) {
            return match ($detail['model_type'] ?? null) {
                Product::class => array_sum($this->sizesByQuantity($detail['sizes'] ?? [])) > 0,
                Piece::class, Supply::class => empty($detail['rows']) && (float) data_get($detail, 'settings.quantity', 0) > 0,
                default => false,
            };
        })->map(fn ($detail) => $detail['model_type'].':'.$detail['model_id'].':'.($detail['destination'] ?? ''))->all();

        $saved = ProductionOrderDetail::withCount('production_order_detail_quantities')
            ->where('production_order_id', $production_order_id)
            ->whereIn('model_type', [Product::class, Piece::class, Supply::class])
            ->get()
            // La tela guarda cantidades por talla y no se quita aquí; los rollos guardan la cantidad en settings
            ->reject(fn ($detail) => $detail->model_type === Supply::class && $detail->production_order_detail_quantities_count > 0)
            ->reject(fn ($detail) => in_array($detail->model_type.':'.$detail->model_id.':'.($detail->destination ?? ''), $kept, true));

        return [
            'zero_products' => $saved->where('model_type', Product::class)
                ->filter(fn ($detail) => $detail->production_order_detail_quantities()->sum('quantity') > 0)
                ->pluck('id')->values()->all(),
            'delete' => $saved->whereIn('model_type', [Piece::class, Supply::class])->pluck('id')->values()->all(),
        ];
    }

    /**
     * Calcula una reasignación de curva sin escribir nada: pasa unidades de una o varias órdenes (los orígenes) a otra.
     * Por origen y talla descuenta lo pedido de sus destinos marcados, en ese orden. Si lo pedido supera lo disponible, el
     * origen es la misma orden, está cancelado o está repetido, no hay plan para ese origen y queda su error.
     *
     * @param  array<int, array{production_order_id: int, selected_rows: array<int, string>, reassigned_details: array<int, array>}>  $origins
     * @return array{updates: array<int, int>, origins: array<int, int>, errors: array<int, array<int, string>>}
     *         updates: cantidad nueva por id de ProductionOrderDetailQuantities; origins: ids de los lotes de origen;
     *         errors: mensajes por posición del origen en la lista.
     */
    public function planReassignment(array $origins, ?int $production_order_id): array
    {
        $updates = [];
        $links = [];
        $errors = [];
        $seen = [];

        $orders = ProductionOrder::whereIn('id', collect($origins)->pluck('production_order_id')->filter(fn ($id) => is_numeric($id)))->get()->keyBy('id');
        $details_by_origin = ProductionOrderDetail::with('production_order_detail_quantities')
            ->whereIn('production_order_id', $orders->keys())
            ->where('model_type', Product::class)
            ->get()
            ->groupBy('production_order_id');
        $size_names = null;

        foreach ($origins as $index => $origin) {
            if (! is_array($origin) || empty($origin['selected_rows'])) {
                continue;
            }

            $origin_id = (int) ($origin['production_order_id'] ?? 0);
            $production_order_origin = $orders->get($origin_id);

            if (! $production_order_origin) {
                continue;
            }

            if ($production_order_id !== null && $origin_id === $production_order_id) {
                $errors[$index][] = 'No se puede reasignar curva desde la misma orden.';

                continue;
            }

            if ($production_order_origin->status === ProductionOrder::CANCELLED) {
                $errors[$index][] = 'No se puede reasignar curva de un lote cancelado.';

                continue;
            }

            if (isset($seen[$origin_id])) {
                $errors[$index][] = 'Este lote está repetido como origen.';

                continue;
            }

            $seen[$origin_id] = true;
            $requested = [];

            foreach ((array) ($origin['reassigned_details'] ?? []) as $detail) {
                foreach ((array) ($detail['sizes'] ?? []) as $size) {
                    if (! is_array($size)) {
                        continue;
                    }

                    $size_id = (int) ($size['size_id'] ?? 0);
                    $quantity = (int) ($size['quantity'] ?? 0);

                    if ($size_id > 0 && $quantity > 0) {
                        $requested[$size_id] = ($requested[$size_id] ?? 0) + $quantity;
                    }
                }
            }

            $origin_details = $details_by_origin->get($origin_id, collect());

            foreach ($requested as $size_id => $quantity_to_subtract) {
                $rows = [];
                $available = 0;

                foreach ((array) $origin['selected_rows'] as $location) {
                    $row = $origin_details->firstWhere('destination', $location)
                        ?->production_order_detail_quantities
                        ->firstWhere('size_id', $size_id);

                    $current = $row ? ($updates[$row->id] ?? (int) $row->quantity) : 0;

                    if ($current > 0) {
                        $rows[] = [$row->id, $current];
                        $available += $current;
                    }
                }

                if ($quantity_to_subtract > $available) {
                    $size_names ??= Size::withTrashed()->pluck('name', 'id');
                    $errors[$index][] = 'No hay suficientes unidades de la talla '.($size_names[$size_id] ?? $size_id).' en el origen: se piden '.$quantity_to_subtract.' y hay '.$available.'.';

                    continue;
                }

                $remaining = $quantity_to_subtract;

                foreach ($rows as [$row_id, $current]) {
                    if ($remaining <= 0) {
                        break;
                    }

                    $amount_to_subtract = min($current, $remaining);
                    $updates[$row_id] = $current - $amount_to_subtract;
                    $remaining -= $amount_to_subtract;
                }
            }

            $links[] = $origin_id;
        }

        return ['updates' => $updates, 'origins' => $links, 'errors' => $errors];
    }

    /**
     * Errores de una reasignación por posición del origen en la lista, para los Requests.
     *
     * @return array<int, array<int, string>>
     */
    public function reassignmentErrors(array $origins, ?int $production_order_id): array
    {
        return $this->planReassignment($origins, $production_order_id)['errors'];
    }

    /**
     * Reasignación de curva: descuenta de cada origen por talla y registra en la orden que recibe de cuál salió cada una.
     * Primero lo calcula todo y, si algo no alcanza, falla antes de escribir (nunca descarta un sobrante en silencio).
     *
     * @param  array<int, array{production_order_id: int, selected_rows: array<int, string>, reassigned_details: array<int, array>}>  $origins
     */
    public function reassign(array $origins, int $production_order_id): void
    {
        $plan = $this->planReassignment($origins, $production_order_id);

        if ($plan['errors']) {
            throw new \DomainException(collect($plan['errors'])->flatten()->first());
        }

        ProductionOrderDetailQuantities::whereIn('id', array_keys($plan['updates']))->get()
            ->each(fn (ProductionOrderDetailQuantities $quantity) => $quantity->update(['quantity' => $plan['updates'][$quantity->id]]));

        foreach ($plan['origins'] as $origin_id) {
            ProductionOrderDetail::firstOrCreate([
                'production_order_id' => $production_order_id,
                'model_type' => ProductionOrder::class,
                'model_id' => $origin_id,
                'destination' => null,
            ]);
        }
    }
}
