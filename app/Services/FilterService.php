<?php

namespace App\Services;

use App\Models\DispatchOrderDetail;
use App\Models\Headquarter;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\Size;
use App\Models\Warehouse;
use Illuminate\Support\Collection;

/**
 * Lo que consulta el filtro: las referencias con pedidos aprobados, los pedidos de una referencia y el inventario de la
 * referencia en cada bodega (de Siesa, de Visual TNS o el propio de Kanri) menos lo comprometido en las órdenes de despacho.
 */
class FilterService
{
    public const SOURCE_OK = 'ok';

    public const SOURCE_EMPTY = 'sin_informacion';

    public const SOURCE_ERROR = 'error';

    public const SOURCE_DISCONNECTED = 'sin_conexion';

    /**
     * Detalles de pedido que el filtro puede comprometer: aprobados, de pedidos de la sede aprobados por el vendedor y por
     * cartera (solo aprobados: los autorizados se despachan directo desde el pedido), que salen de las bodegas indicadas.
     */
    public function details(int $headquarter_id, array $warehouse_ids)
    {
        return OrderDetail::query()
            ->where('status', OrderDetail::APPROVED)
            ->whereIn('warehouse_id', $warehouse_ids)
            ->whereHas('order', fn ($orders) => $orders
                ->where('headquarter_id', $headquarter_id)
                ->where('status_seller', Order::APPROVED)
                ->where('status_managed', Order::APPROVED));
    }

    /**
     * Referencias con detalles para filtrar, de la que más unidades tiene pedidas a la que menos, con su posición en la lista.
     */
    public function references(int $headquarter_id, array $warehouse_ids): Collection
    {
        $details = $this->details($headquarter_id, $warehouse_ids)->with(['product', 'quantities'])->get();

        return $details->groupBy('product_id')
            ->map(fn (Collection $rows) => [
                'product' => $rows->first()->product,
                'details' => $rows->count(),
                'units' => (int) $rows->sum(fn ($detail) => $detail->quantities->sum('quantity')),
            ])
            ->sortByDesc('units')
            ->values()
            ->map(fn (array $row, int $index) => ['position' => $index + 1] + $row);
    }

    /**
     * Inventario de la referencia en una bodega: de cada sistema con el que se sincroniza (Siesa o Visual TNS) o, si no se
     * sincroniza con ninguno, el que se carga en Kanri. Menos lo comprometido en las órdenes de despacho.
     * Cada talla va como `size_id => unidades`. El centro de operación de Siesa es el de la sede (`settings.syncs`).
     *
     * @return array{warehouse: Warehouse, sources: array<int, array<string, mixed>>, stock: Collection, committed: Collection, available: Collection}
     */
    public function inventory(Product $product, Warehouse $warehouse, Headquarter $headquarter): array
    {
        $sizes = Size::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [strtoupper($name) => $id]);
        $syncs = collect(data_get($warehouse->settings, 'syncs', []));
        $sources = [];

        if ($syncs->isEmpty()) {
            $stock = Inventory::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)
                ->selectRaw('size_id, SUM(quantity) as quantity')->groupBy('size_id')->pluck('quantity', 'size_id')->map(fn ($q) => (int) $q);

            $sources[] = $this->source('kanri', (string) data_get($warehouse->settings, 'code'), $stock);
        }

        foreach ($syncs as $sync) {
            $system = data_get($sync, 'system');
            $code = (string) data_get($sync, 'code');

            if ($system === 'siesa') {
                try {
                    $operation_center = (string) data_get(collect(data_get($headquarter->settings, 'syncs', []))->firstWhere('system', 'siesa'), 'code');

                    if ($operation_center === '') {
                        throw new \RuntimeException('La sede '.$headquarter->name.' no tiene configurado el código de Siesa.');
                    }

                    $stock = app(SiesaService::class)->inventory($product->code, $code, $operation_center)
                        ->mapWithKeys(fn ($quantity, $name) => $sizes->has($name) ? [$sizes[$name] => $quantity] : []);

                    $sources[] = $this->source($system, $code, $stock);
                } catch (\Throwable $e) {
                    $sources[] = $this->source($system, $code, collect(), self::SOURCE_ERROR, $e->getMessage());
                }
            } else {
                try {
                    $branch = (string) data_get(collect(data_get($headquarter->settings, 'syncs', []))->firstWhere('system', 'tns'), 'code');

                    if ($branch === '') {
                        throw new \RuntimeException('La sede '.$headquarter->name.' no tiene configurado el código de Visual TNS.');
                    }

                    $stock = app(TnsService::class)->inventory($product->code, $code, $branch)
                        ->mapWithKeys(fn ($quantity, $size) => $sizes->has('T'.$size) ? [$sizes['T'.$size] => $quantity] : []);

                    $sources[] = $this->source($system, $code, $stock);
                } catch (\Throwable $e) {
                    $sources[] = $this->source($system, $code, collect(), $e->getMessage() === TnsService::DISCONNECTED ? self::SOURCE_DISCONNECTED : self::SOURCE_ERROR, $e->getMessage());
                }
            }
        }

        $stock = collect($sources)->where('status', self::SOURCE_OK)->reduce(
            fn (Collection $total, array $source) => $source['sizes']->reduce(fn (Collection $carry, $quantity, $size_id) => $carry->put($size_id, $carry->get($size_id, 0) + $quantity), $total),
            collect()
        )->sortKeys();

        $committed = $this->committed($product, $warehouse);

        // Las tallas de la referencia son las que tiene en la bodega, aunque ya estén comprometidas por completo
        $available = $stock->map(fn ($quantity, $size_id) => max(0, $quantity - $committed->get($size_id, 0)));

        return compact('warehouse', 'sources', 'stock', 'committed', 'available');
    }

    /**
     * Unidades de la referencia comprometidas en las órdenes de despacho que salen de la bodega (size_id => unidades): las
     * líneas preparadas, alistadas, empacadas o facturadas de órdenes SIN facturas registradas. Las cantidades de la línea
     * son las filtradas y, tras aprobarse el alistamiento, las alistadas. Con facturas registradas el ERP (Siesa o TNS) ya
     * descontó las unidades del inventario, así que la línea deja de contar; lo despachado tampoco cuenta.
     */
    public function committed(Product $product, Warehouse $warehouse): Collection
    {
        return DispatchOrderDetail::query()
            ->whereIn('status', DispatchOrderDetail::committing_statuses())
            ->whereHas('dispatch_order', fn ($orders) => $orders->where(fn ($invoices) => $invoices->whereNull('settings->invoices')->orWhereJsonLength('settings->invoices', 0)))
            ->whereHas('order_detail', fn ($details) => $details->where('product_id', $product->id)->where('warehouse_id', $warehouse->id))
            ->with('quantities')
            ->get()
            ->flatMap(fn (DispatchOrderDetail $line) => $line->quantities)
            ->groupBy('size_id')
            ->map(fn (Collection $rows) => (int) $rows->sum('quantity'));
    }

    /** @return array<string, mixed> */
    private function source(string $system, string $code, Collection $sizes, ?string $status = null, ?string $message = null): array
    {
        return [
            'system' => $system,
            'code' => $code,
            'status' => $status ?? ($sizes->sum() > 0 ? self::SOURCE_OK : self::SOURCE_EMPTY),
            'message' => $message,
            'sizes' => $sizes,
        ];
    }
}
