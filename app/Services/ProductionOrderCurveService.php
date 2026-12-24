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
use App\Models\Trademark;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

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
     * Error si la curva trae tallas que no son de la marca del producto, o null. Además de las tallas activas de la marca se
     * aceptan las que ya tienen guardadas los lotes de $order_ids (el propio lote y los de origen de una reasignación): las
     * tallas históricas se conservan. Se llama después de sizeErrors, con las tallas ya revisadas. Sin marca no se revisa.
     *
     * @param  array<int, int>  $order_ids
     */
    public function brandSizeError(mixed $sizes, mixed $trademark_id, array $order_ids = []): ?string
    {
        $trademark = is_numeric($trademark_id) ? Trademark::find((int) $trademark_id) : null;
        $size_ids = collect(is_array($sizes) ? $sizes : [])
            ->map(fn ($size) => (int) (is_array($size) ? ($size['size_id'] ?? 0) : 0))
            ->filter()
            ->unique();

        if (! $trademark || $size_ids->isEmpty()) {
            return null;
        }

        $outside = $size_ids->diff($trademark->sizes()->pluck('subitems.id')->map(fn ($id) => (int) $id));

        if ($outside->isNotEmpty() && $order_ids) {
            $outside = $outside->diff(ProductionOrderDetailQuantities::whereIn('size_id', $outside)
                ->whereHas('production_order_detail', fn (Builder $query) => $query->whereIn('production_order_id', $order_ids)->where('model_type', Product::class))
                ->pluck('size_id')
                ->map(fn ($id) => (int) $id));
        }

        return $outside->isNotEmpty() ? 'Hay tallas que no son de la marca.' : null;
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
     * Lo que pide quitar una edición con `removed_details` (una lista de {model_type, model_id, destination}); omitir un elemento
     * ya no lo quita. Un destino de la curva se deja en 0 (no se borra; solo cuenta si tenía unidades), una pieza o un rollo se
     * elimina y la tela no se puede quitar. Cada elemento debe existir en la orden.
     *
     * @param  array<int, mixed>  $removed
     * @return array{zero_products: array<int, int>, delete: array<int, int>, errors: array<int, string>, types: array<int, string>}
     */
    public function removalPlan(int $production_order_id, array $removed): array
    {
        $saved = ProductionOrderDetail::withCount('production_order_detail_quantities')
            ->where('production_order_id', $production_order_id)
            ->whereIn('model_type', [Product::class, Piece::class, Supply::class])
            ->get();
        $zero = [];
        $delete = [];
        $types = [];
        $errors = [];

        foreach ($removed as $index => $item) {
            $type = is_array($item) ? ($item['model_type'] ?? null) : null;
            $model_id = (int) (is_array($item) ? ($item['model_id'] ?? 0) : 0);
            $destination = $type === Product::class && is_array($item) ? ($item['destination'] ?? null) : null;

            if ($type === Product::class && empty($destination)) {
                $errors[$index] = 'El destino es obligatorio para los productos.';

                continue;
            }

            $detail = $saved->first(fn ($detail) => $detail->model_type === $type && (int) $detail->model_id === $model_id && ($detail->destination ?? null) === $destination);

            if (! $detail) {
                $errors[$index] = 'No existe en esta orden.';

                continue;
            }

            if ($type === Supply::class && $detail->production_order_detail_quantities_count > 0) {
                $errors[$index] = 'La tela no se puede quitar.';

                continue;
            }

            if ($type === Product::class) {
                if ($detail->production_order_detail_quantities()->sum('quantity') > 0) {
                    $zero[] = $detail->id;
                    $types[] = $type;
                }

                continue;
            }

            $delete[] = $detail->id;
            $types[] = $type;
        }

        return ['zero_products' => $zero, 'delete' => $delete, 'errors' => $errors, 'types' => $types];
    }

    /**
     * Error si una edición de la curva deja el lote sin unidades. El total es lo guardado por destino, con las tallas que llegan
     * encima y en 0 los destinos que se quitan ($zeroed_ids, de removalPlan). Un destino puede quedar en 0; el lote entero, no.
     *
     * @param  array<int, mixed>  $details
     * @param  array<int, int>  $zeroed_ids
     */
    public function emptyCurveError(int $production_order_id, array $details, array $zeroed_ids = []): ?string
    {
        $sent = collect($details)->filter(fn ($detail) => is_array($detail) && ($detail['model_type'] ?? null) === Product::class);
        $stored = ProductionOrderDetail::with('production_order_detail_quantities')
            ->where('production_order_id', $production_order_id)
            ->where('model_type', Product::class)
            ->get();
        $total = 0;

        foreach ($stored as $stored_detail) {
            if (in_array($stored_detail->id, $zeroed_ids)) {
                continue;
            }

            $sizes = $stored_detail->production_order_detail_quantities
                ->mapWithKeys(fn ($row) => [(int) $row->size_id => (int) $row->quantity])
                ->all();

            foreach ($sent->where('destination', $stored_detail->destination) as $detail) {
                foreach ((array) ($detail['sizes'] ?? []) as $size) {
                    if (is_array($size) && isset($size['size_id'])) {
                        $sizes[(int) $size['size_id']] = (int) ($size['quantity'] ?? 0);
                    }
                }
            }

            $total += array_sum($sizes);
        }

        // Los destinos que la edición agrega
        foreach ($sent as $detail) {
            if (! $stored->contains('destination', $detail['destination'] ?? null)) {
                $total += (int) collect((array) ($detail['sizes'] ?? []))->sum(fn ($size) => is_array($size) ? (int) ($size['quantity'] ?? 0) : 0);
            }
        }

        return $total > 0 ? null : 'El lote no puede quedar sin unidades: al menos un destino debe tener curva.';
    }

    /**
     * Si los elementos de `production_order_details` que llegan son iguales a lo guardado: la curva de cada destino (producto y
     * unidades por talla), las cantidades de la tela por talla (sin importar en qué fila están) y la cantidad de cada pieza o
     * rollo. Un elemento que no existe aún cuenta como cambio.
     *
     * @param  array<int, mixed>  $details
     */
    public function detailsUnchanged(int $production_order_id, array $details): bool
    {
        $saved = ProductionOrderDetail::with('production_order_detail_quantities')->where('production_order_id', $production_order_id)->get();

        foreach ($details as $detail) {
            if (! is_array($detail)) {
                return false;
            }

            $type = $detail['model_type'] ?? null;
            $model_id = (int) ($detail['model_id'] ?? 0);
            $destination = $detail['destination'] ?? null;

            if ($type === Product::class) {
                $stored = $saved->first(fn ($item) => $item->model_type === $type && ($item->destination ?? null) === $destination);
                $current = $stored ? $this->sizesByQuantity($stored->production_order_detail_quantities->map(fn ($row) => ['size_id' => $row->size_id, 'quantity' => $row->quantity])->all()) : [];
                $sent = $this->sizesByQuantity($detail['sizes'] ?? []);

                if ($sent !== $current || ($sent !== [] && (int) $stored?->model_id !== $model_id)) {
                    return false;
                }

                continue;
            }

            if ($type === Supply::class && ! empty($detail['rows'])) {
                $stored = $saved->first(fn ($item) => $item->model_type === $type && (int) $item->model_id === $model_id && $item->production_order_detail_quantities->isNotEmpty());

                if (! $stored) {
                    return false;
                }

                $lines = fn ($sizes) => collect($sizes)->filter(fn ($size) => (int) ($size['quantity'] ?? 0) > 0)->map(fn ($size) => (int) $size['size_id'].':'.(int) $size['quantity'])->sort()->values()->all();

                if ($lines(collect($detail['rows'])->flatMap(fn ($row) => $row['sizes'] ?? [])->all()) !== $lines($stored->production_order_detail_quantities->map(fn ($row) => ['size_id' => $row->size_id, 'quantity' => $row->quantity])->all())) {
                    return false;
                }

                continue;
            }

            $stored = $saved->first(fn ($item) => $item->model_type === $type && (int) $item->model_id === $model_id && ($item->destination ?? null) === null && $item->production_order_detail_quantities->isEmpty());

            if (! $stored || (float) data_get($stored->settings, 'quantity', 0) !== (float) data_get($detail, 'settings.quantity', 0)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Calcula una reasignación de curva sin escribir nada: pasa unidades de una o varias órdenes (los orígenes) a otra.
     * Por origen y talla descuenta lo pedido de sus destinos marcados, en ese orden. Si lo pedido supera lo disponible, el
     * origen es la misma orden, está cancelado o está repetido, sus cantidades no son válidas (sizeErrors) o no pide ninguna
     * unidad, no hay plan para ese origen y queda su error; sin unidades tampoco queda como origen.
     *
     * @param  array<int, array{production_order_id: int, selected_rows: array<int, string>, reassigned_details: array<int, array>}>  $origins
     * @return array{updates: array<int, int>, origins: array<int, int>, errors: array<int, array<int, string>>}
     *                                                                                                           updates: cantidad nueva por id de ProductionOrderDetailQuantities; origins: ids de los lotes de origen;
     *                                                                                                           errors: mensajes por posición del origen en la lista.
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
            $size_errors = [];

            foreach ((array) ($origin['reassigned_details'] ?? []) as $detail) {
                $size_errors = [...$size_errors, ...$this->sizeErrors(is_array($detail) ? ($detail['sizes'] ?? null) : null, false)];
            }

            if ($size_errors) {
                $errors[$index] = array_values(array_unique($size_errors));

                continue;
            }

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

            if (! $requested) {
                $errors[$index][] = 'Este lote no entrega ninguna unidad: indica al menos una talla con cantidad.';

                continue;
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
     * Error si el lote que recibe la curva está o queda Cancelado ($status es el que llega o, si no llega, el guardado): un lote
     * cancelado no puede ser origen, así que las unidades que recibiera no se podrían sacar.
     */
    public function receiverError(?string $status): ?string
    {
        return $status === ProductionOrder::CANCELLED ? 'No se puede reasignar curva a un lote Cancelado.' : null;
    }

    /**
     * Error si, en una reasignación, la curva con la que queda el lote que recibe no es exactamente lo que le entregan los
     * lotes de origen, o null. La reasignación es total: reemplaza toda la curva, así que por talla (sumando los destinos
     * del lote) lo que queda debe ser igual a lo recibido, y una talla que no se recibe queda en 0. Lo que queda es lo que
     * llega en $details y, para lo que no llega, lo guardado en $order_id; un destino de $removed queda en 0. Se revisa
     * antes de escribir: sin esto el origen perdería unidades que nadie recibe.
     */
    public function receivedCurveError(array $origins, mixed $details, ?int $order_id, mixed $removed = null): ?string
    {
        $received = [];

        foreach ($origins as $origin) {
            foreach ((array) (is_array($origin) ? ($origin['reassigned_details'] ?? []) : []) as $detail) {
                foreach ((array) (is_array($detail) ? ($detail['sizes'] ?? []) : []) as $size) {
                    if (is_array($size) && is_numeric($size['size_id'] ?? null) && is_numeric($size['quantity'] ?? null)) {
                        $received[(int) $size['size_id']] = ($received[(int) $size['size_id']] ?? 0) + (int) $size['quantity'];
                    }
                }
            }
        }

        // Curva guardada: [destino => [talla => cantidad]]
        $curve = [];
        $destinations = [];

        if ($order_id) {
            $stored_details = ProductionOrderDetail::with(['production_order_detail_quantities'])
                ->where('production_order_id', $order_id)
                ->where('model_type', Product::class)
                ->get();

            foreach ($stored_details as $stored_detail) {
                $destinations[(int) $stored_detail->id] = (string) $stored_detail->destination;

                foreach ($stored_detail->production_order_detail_quantities as $stored_quantity) {
                    $curve[(string) $stored_detail->destination][(int) $stored_quantity->size_id] = (int) $stored_quantity->quantity;
                }
            }
        }

        foreach (is_array($removed) ? $removed : [] as $removed_detail) {
            if (is_array($removed_detail) && ($removed_detail['model_type'] ?? null) === Product::class && is_string($removed_detail['destination'] ?? null)) {
                unset($curve[$removed_detail['destination']]);
            }
        }

        foreach (is_array($details) ? $details : [] as $detail) {
            if (! is_array($detail) || ($detail['model_type'] ?? null) !== Product::class) {
                continue;
            }

            $destination = is_numeric($detail['id'] ?? null) && isset($destinations[(int) $detail['id']])
                ? $destinations[(int) $detail['id']]
                : (is_string($detail['destination'] ?? null) ? $detail['destination'] : '');

            foreach ((array) ($detail['sizes'] ?? []) as $size) {
                if (is_array($size) && is_numeric($size['size_id'] ?? null) && is_numeric($size['quantity'] ?? null)) {
                    $curve[$destination][(int) $size['size_id']] = (int) $size['quantity'];
                }
            }
        }

        $final = [];

        foreach ($curve as $quantities) {
            foreach ($quantities as $size_id => $quantity) {
                $final[$size_id] = ($final[$size_id] ?? 0) + $quantity;
            }
        }

        foreach (array_unique([...array_keys($received), ...array_keys($final)]) as $size_id) {
            if (($final[$size_id] ?? 0) !== ($received[$size_id] ?? 0)) {
                return sprintf(
                    'El lote queda con %d unidades de la talla %s y recibe %d de los lotes de origen: la reasignación reemplaza toda la curva.',
                    $final[$size_id] ?? 0,
                    Size::withTrashed()->find($size_id)?->name ?? $size_id,
                    $received[$size_id] ?? 0
                );
            }
        }

        return null;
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

    /**
     * Detalles de tela de una orden (los de un insumo de un tipo marcado como tela; los rollos también son detalles de insumo
     * y no cuentan), del más viejo al más nuevo, con cuántas cantidades por talla y cuántos movimientos tiene cada uno.
     *
     * @return Collection<int, ProductionOrderDetail>
     */
    public function fabricDetails(int $production_order_id): Collection
    {
        return ProductionOrderDetail::withCount(['production_order_detail_quantities', 'movements'])
            ->where('production_order_id', $production_order_id)
            ->where('model_type', Supply::class)
            ->whereIn('model_id', Supply::withTrashed()
                ->whereHas('supply_type', fn (Builder $query) => $query->where('settings->paragraph', 'fabric'))
                ->select('subitems.id'))
            ->orderBy('id')
            ->get();
    }

    /**
     * Antes de guardar la tela de una orden con otra tela: el detalle de tela que ya tiene se pasa a la tela nueva en vez de
     * crear uno más, así la orden nunca queda con dos. Si ya hay un detalle de esa tela no hace nada. Si el detalle que se
     * reutilizaría tiene movimientos no lo cambia (se avisa en el log) y se crea el nuevo como siempre.
     */
    public function alignFabricDetail(int $production_order_id, int $fabric_id): void
    {
        $details = $this->fabricDetails($production_order_id);

        if ($details->isEmpty() || $details->contains('model_id', $fabric_id)) {
            return;
        }

        $detail = $details->sortByDesc('production_order_detail_quantities_count')->first();

        if ($detail->movements_count > 0) {
            Log::warning('La tela de la orden cambió pero su detalle anterior tiene movimientos: no se reutilizó.', ['production_order_id' => $production_order_id, 'production_order_detail_id' => $detail->id]);

            return;
        }

        $detail->update(['model_id' => $fabric_id]);
    }
}
