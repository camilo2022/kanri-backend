<?php

namespace App\Services;

use App\Models\Color;
use App\Models\Product;
use App\Models\Size;
use App\Models\Warehouse;

/**
 * Sincroniza el inventario de una bodega con los sistemas de su `settings.syncs` (Siesa y Visual TNS). Primero reúne todas las
 * filas de todos los sistemas y solo entonces reemplaza el inventario: si un sistema falla o no devuelve nada, la bodega
 * conserva lo que tenía.
 */
class InventorySyncService
{
    /**
     * Devuelve las filas guardadas y las unidades que no se cargaron porque su referencia, talla o color no existe en Kanri.
     *
     * @return array{rows: int, units: int, skipped_units: int, missing: array<string, array<int, string>>}
     */
    public function sync(Warehouse $warehouse): array
    {
        // Lo que se despache mientras se consulta todavía no viene descontado: la fecha de la carga es la del inicio
        $started_at = now();
        $items = $this->items($warehouse);

        $products = Product::pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper(trim($code)) => $id]);
        $sizes = Size::where('settings->finished_product', true)->get()->mapWithKeys(fn (Size $size) => [strtoupper($size->settings->code) => $size->id]);
        $colors = Color::all()->mapWithKeys(fn (Color $color) => [strtoupper($color->settings->code) => $color->id]);

        $rows = [];
        $skipped_units = 0;
        $missing = ['products' => [], 'sizes' => [], 'colors' => []];

        foreach ($items as $item) {
            $product_id = $products->get($item['reference']);
            $size_id = $sizes->get($item['size']);
            $color_id = $colors->get($item['color']);

            if (! $product_id || ! $size_id || ! $color_id) {
                $skipped_units += $item['quantity'];

                foreach (['products' => [$product_id, 'reference'], 'sizes' => [$size_id, 'size'], 'colors' => [$color_id, 'color']] as $type => [$id, $field]) {
                    if (! $id) {
                        $missing[$type][$item[$field]] = $item[$field];
                    }
                }

                continue;
            }

            $key = $product_id.'-'.$size_id.'-'.$color_id;
            $rows[$key] ??= ['product_id' => $product_id, 'size_id' => $size_id, 'color_id' => $color_id, 'quantity' => 0];
            $rows[$key]['quantity'] += $item['quantity'];
        }

        if (! $rows) {
            throw new \RuntimeException('Ninguna fila de la bodega '.$warehouse->name.' coincide con las referencias, tallas y colores de Kanri.');
        }

        $rows = array_map(fn ($row) => ['quantity' => max(0, $row['quantity'])] + $row, array_values($rows));

        app(InventoryService::class)->replace($warehouse->id, $rows, $started_at);

        return [
            'rows' => count($rows),
            'units' => array_sum(array_column($rows, 'quantity')),
            'skipped_units' => $skipped_units,
            'missing' => array_map('array_values', $missing),
        ];
    }

    /**
     * Filas de la bodega en todos sus sistemas, consultadas con el código de cada sede que la usa (centro de operación en
     * Siesa, sucursal en TNS).
     *
     * @return array<int, array{reference: string, size: string, color: string, quantity: int}>
     */
    private function items(Warehouse $warehouse): array
    {
        $items = [];

        foreach ($warehouse->settings->syncs as $sync) {
            $codes = $warehouse->headquarters
                ->map(fn ($headquarter) => data_get(collect(data_get($headquarter->settings, 'syncs', []))->firstWhere('system', $sync->system), 'code'))
                ->filter()->unique();

            $service = app($sync->system === 'siesa' ? SiesaService::class : TnsService::class);
            $found = $codes->flatMap(fn ($code) => $service->warehouseInventory($sync->code, $code))->all();

            if (! $found) {
                throw new \RuntimeException('La bodega '.$sync->code.' no devolvió inventario en '.($sync->system === 'siesa' ? 'Siesa' : 'Visual TNS').'.');
            }

            $items = array_merge($items, $found);
        }

        return $items;
    }
}
