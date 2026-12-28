<?php

namespace App\Http\Resources\Inventory;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class InventoryCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'inventories' => $this->collection->map(function ($inventory) {
                return [
                    'id' => $inventory->id,
                    'warehouse' => $inventory->warehouse?->only(['id', 'name', 'settings']),
                    'product' => $inventory->product?->only(['id', 'code']),
                    'size' => $inventory->size?->only(['id', 'name']),
                    'color' => $inventory->color?->only(['id', 'name', 'settings']),
                    'quantity' => $inventory->quantity,
                    'updated_at' => $this->formatDate($inventory->updated_at),
                ];
            }),
            'meta' => [
                'pagination' => $this->paginationMeta(),
            ],
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }

    protected function paginationMeta()
    {
        return [
            'total' => $this->total(),
            'count' => $this->count(),
            'per_page' => $this->perPage(),
            'current_page' => $this->currentPage(),
            'total_pages' => $this->lastPage(),
        ];
    }
}
