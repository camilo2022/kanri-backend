<?php

namespace App\Http\Resources\Filter;

use Illuminate\Http\Resources\Json\JsonResource;

/** Inventario de una referencia en las bodegas que se filtran: `$this->resource` es ['product', 'sizes', 'warehouses']. */
class FilterInventoryResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'product' => $this['product']->only(['id', 'code']),
            'sizes' => $this['sizes']->map(fn ($size) => $size->only(['id', 'name']))->values(),
            'warehouses' => collect($this['warehouses'])->map(fn (array $inventory) => [
                'warehouse' => $inventory['warehouse']->only(['id', 'name']),
                'sources' => collect($inventory['sources'])->map(fn (array $source) => [
                    'system' => $source['system'],
                    'code' => $source['code'],
                    'status' => $source['status'],
                    'message' => $source['message'],
                    'sizes' => $source['sizes'],
                ])->values(),
                'stock' => $inventory['stock'],
                'committed' => $inventory['committed'],
                'available' => $inventory['available'],
            ])->values(),
        ];
    }
}
