<?php

namespace App\Services;

use App\Imports\InventoryImport;
use App\Models\Color;
use App\Models\Employee;
use App\Models\Headquarter;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\Size;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class InventoryService
{
    /**
     * Bodegas de la sede.
     */
    public function warehouseIds(int $headquarter_id): Collection
    {
        return Headquarter::find($headquarter_id)?->warehouses()->pluck('subitems.id') ?? collect();
    }

    /**
     * Bodegas de la sede que el empleado tiene asignadas. Sin bodegas asignadas no ve ninguna, igual que con las zonas.
     */
    public function employeeWarehouseIds(int $headquarter_id, ?Employee $employee): Collection
    {
        return $this->warehouseIds($headquarter_id)->intersect($employee?->warehouses()->pluck('subitems.id') ?? collect())->values();
    }

    /**
     * Unidades disponibles por talla (size_id => unidades) de una referencia en las bodegas de la sede, o solo en una bodega. En cada bodega, el inventario menos lo ya comprometido: las referencias de pedidos con el detalle
     * aprobado por cartera o comprometido que salen de esa misma bodega (proyección 5 y aprobado 3: quedan 2 para vender),
     * y lo despachado después de la última carga o sincronización de la bodega (5 con 5 despachados: quedan 0).
     * `except_order_id` deja por fuera un pedido (el que se está evaluando).
     */
    public function available(int $headquarter_id, int $product_id, ?int $warehouse_id = null, ?int $except_order_id = null): Collection
    {
        $warehouses = $warehouse_id ? collect([$warehouse_id]) : $this->warehouseIds($headquarter_id);

        $product = Product::findOrFail($product_id);

        $stock = $product->inventories()
            ->whereIn('warehouse_id', $warehouses)
            ->get()
            ->groupBy(['warehouse_id', 'size_id']);

        // Última carga o sincronización de cada bodega: lo despachado antes ya viene descontado en el inventario
        $loaded_at = Inventory::query()
            ->whereIn('warehouse_id', $warehouses)
            ->selectRaw('warehouse_id, MAX(updated_at) as loaded_at')
            ->groupBy('warehouse_id')
            ->pluck('loaded_at', 'warehouse_id');

        // Lo despachado (estado final) resta mientras el inventario no se haya vuelto a cargar
        $committed = $product->order_details()
            ->with('quantities')
            ->whereIn('warehouse_id', $warehouses)
            ->whereIn('status', [OrderDetail::APPROVED, OrderDetail::COMMITTED, OrderDetail::DISPATCHED])
            ->when($except_order_id, fn ($query) => $query->where('order_id', '<>', $except_order_id))
            ->get()
            ->reject(fn ($detail) => $detail->status === OrderDetail::DISPATCHED && $detail->updated_at->lte($loaded_at[$detail->warehouse_id] ?? '1970-01-01'))
            ->flatMap(fn ($detail) => $detail->quantities->map(fn ($row) => ['warehouse_id' => $detail->warehouse_id, 'size_id' => $row->size_id, 'quantity' => $row->quantity]))
            ->groupBy(fn ($row) => $row['warehouse_id'].'-'.$row['size_id'])
            ->map(fn ($rows) => (int) $rows->sum('quantity'));

        return $stock
            ->flatMap(fn ($sizes, $warehouse) => $sizes->map(fn ($rows, $size_id) => ['size_id' => $size_id, 'quantity' => max(0, (int) $rows->sum('quantity') - $committed->get($warehouse.'-'.$size_id, 0))])->values())
            ->groupBy('size_id')
            ->map(fn ($rows) => $rows->sum('quantity'));
    }

    /**
     * Tallas (size_id) en las que no alcanzan las unidades pedidas de una bodega (size_id => cantidad pedida).
     */
    public function shortSizes(int $headquarter_id, int $warehouse_id, int $product_id, array $requested, ?int $except_order_id = null): array
    {
        $available = $this->available($headquarter_id, $product_id, $warehouse_id, $except_order_id);

        return collect($requested)
            ->filter(fn ($quantity, $size_id) => $quantity > $available->get($size_id, 0))
            ->keys()
            ->all();
    }

    /**
     * Mensaje de error si la curva que queda de la referencia en la bodega, después de restar lo pedido, no es vendible
     * (null si lo es). Las tallas de la referencia son las que tiene en el inventario de la bodega, en el orden de las tallas.
     * Con menos de 3 tallas disponibles no se valida. Después del pedido deben quedar unidades en 3 tallas seguidas como
     * mínimo y sin una talla intermedia agotada; se pueden agotar las tallas de las puntas, o todas.
     */
    public function brokenCurve(int $headquarter_id, int $warehouse_id, int $product_id, array $requested, ?int $except_order_id = null): ?string
    {
        return $this->curveError($this->available($headquarter_id, $product_id, $warehouse_id, $except_order_id), $requested);
    }

    /**
     * Mensaje de error si, restando lo pedido (size_id => unidades) del disponible (size_id => unidades, con las tallas de la
     * referencia aunque estén en 0), la curva que queda no es vendible; null si lo es. Mismas reglas de `brokenCurve`.
     */
    public function curveError(Collection $available, array $requested): ?string
    {
        $available = $available->sortKeys();

        if ($available->filter(fn ($quantity) => $quantity > 0)->count() < 3) {
            return null;
        }

        $left = $available->map(fn ($quantity, $size_id) => $quantity - (int) ($requested[$size_id] ?? 0));
        $with_units = $left->filter(fn ($quantity) => $quantity > 0)->keys();

        if ($with_units->isEmpty()) {
            return null;
        }

        $sizes = $left->keys();
        $gaps = $sizes
            ->slice($sizes->search($with_units->first()), $sizes->search($with_units->last()) - $sizes->search($with_units->first()) + 1)
            ->filter(fn ($size_id) => $left[$size_id] <= 0);

        if ($gaps->isNotEmpty()) {
            return 'La curva que queda no es vendible: se agotaría la talla '.Size::whereIn('id', $gaps)->pluck('name')->implode(', ').' entre tallas con unidades.';
        }

        if ($with_units->count() < 3) {
            return 'La curva que queda no es vendible: deben quedar unidades en 3 tallas seguidas como mínimo.';
        }

        return null;
    }

    /**
     * Lee el archivo de carga masiva (referencia, talla, color, cantidad) y lo valida completo.
     * Devuelve las filas listas para guardar y los errores por fila (sin guardar nada).
     */
    public function readUpload(UploadedFile $file): array
    {
        $import = new InventoryImport;
        Excel::import($import, $file);

        $products = Product::pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper(trim($code)) => $id]);
        $sizes = Size::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [strtoupper(trim($name)) => $id]);
        $colors = Color::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtoupper(trim($name)) => $id]);

        $rows = [];
        $errors = [];

        foreach (($import->rows ?? collect()) as $index => $row) {
            $line = $index + 2;
            $product = strtoupper(trim((string) ($row['referencia'] ?? '')));
            $size = strtoupper(trim((string) ($row['talla'] ?? '')));
            $color = mb_strtoupper(trim((string) ($row['color'] ?? '')));
            $quantity = $row['cantidad'] ?? null;

            if ($product === '' && $size === '' && $color === '' && ($quantity === null || $quantity === '')) {
                continue;
            }

            // Excel entrega la talla «06» como el número 6
            $size_id = $sizes->get($size) ?? (is_numeric($size) ? $sizes->get(sprintf('%02d', (int) $size)) : null);

            $row_errors = [];
            if (! $products->has($product)) {
                $row_errors[] = 'la referencia "'.$product.'" no existe';
            }
            if (! $size_id) {
                $row_errors[] = 'la talla "'.$size.'" no existe';
            }
            if (! $colors->has($color)) {
                $row_errors[] = 'el color "'.$color.'" no existe';
            }
            if (! is_numeric($quantity) || (int) $quantity != $quantity || $quantity < 0) {
                $row_errors[] = 'la cantidad debe ser un entero mayor o igual a 0';
            }

            if ($row_errors) {
                $errors[] = 'Fila '.$line.': '.implode('; ', $row_errors).'.';

                continue;
            }

            $key = $products[$product].'-'.$size_id.'-'.$colors[$color];

            if (isset($rows[$key])) {
                $errors[] = 'Fila '.$line.': la referencia, talla y color ya están en el archivo.';

                continue;
            }

            $rows[$key] = ['product_id' => $products[$product], 'size_id' => $size_id, 'color_id' => $colors[$color], 'quantity' => (int) $quantity];
        }

        if (! $rows && ! $errors) {
            $errors[] = 'El archivo no tiene filas con inventario.';
        }

        return ['rows' => array_values($rows), 'errors' => $errors];
    }

    /**
     * La carga masiva actualiza el inventario de la bodega: busca cada referencia, talla y color y la actualiza, o la crea si no
     * existe. Las filas nunca se borran: las que no vienen en el archivo quedan en 0. Todas las filas de la bodega quedan con
     * la fecha de la carga (de ahí se descuenta lo despachado después). Las tallas en 0 también se guardan: son tallas de la
     * referencia agotadas, y cuentan en la curva. La sincronización indica en `$now` cuándo empezó a consultar.
     */
    public function replace(int $warehouse_id, array $rows, ?Carbon $now = null): int
    {
        $now ??= now();

        return DB::transaction(function () use ($warehouse_id, $rows, $now) {
            Inventory::where('warehouse_id', $warehouse_id)->update(['quantity' => 0, 'updated_at' => $now]);

            $rows = collect($rows)
                ->map(fn ($row) => $row + ['warehouse_id' => $warehouse_id, 'created_at' => $now, 'updated_at' => $now]);

            $rows->chunk(500)->each(fn ($chunk) => Inventory::upsert($chunk->all(), ['warehouse_id', 'product_id', 'size_id', 'color_id'], ['quantity', 'updated_at']));

            return $rows->count();
        });
    }

    /**
     * Estado que le toca a cada referencia del pedido al aprobarlo el vendedor (detail_id => estado): agotada si no alcanzan
     * las unidades (o si el vendedor la indicó); si alcanzan, queda pendiente (la agotada vuelve a pendiente y la ya aprobada
     * sigue aprobada). Solo las pendientes, agotadas o aprobadas se reevalúan.
     */
    public function approvalStatuses(Order $order, array $manual_sold_out = []): array
    {
        return $order->details()->with('quantities')->whereIn('status', [OrderDetail::PENDING, OrderDetail::SOLD_OUT, OrderDetail::APPROVED])->get()
            ->mapWithKeys(fn (OrderDetail $detail) => [
                $detail->id => in_array($detail->id, $manual_sold_out)
                    || $this->shortSizes($order->headquarter_id, $detail->warehouse_id, $detail->product_id, $detail->quantities->pluck('quantity', 'size_id')->all(), $order->id)
                        ? OrderDetail::SOLD_OUT
                        : ($detail->status === OrderDetail::APPROVED ? OrderDetail::APPROVED : OrderDetail::PENDING),
            ])
            ->all();
    }
}
