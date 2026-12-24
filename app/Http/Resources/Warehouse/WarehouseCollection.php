<?php

namespace App\Http\Resources\Warehouse;

use App\Support\AuditResolver;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class WarehouseCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\Warehouse::class, $this->collection->pluck('id')->all());

        return [
            'warehouses' => $this->collection->map(function ($warehouse) use ($audited) {
                return [
                    'id' => $warehouse->id,
                    'has_audits' => isset($audited[$warehouse->id]),
                    'item' => $warehouse->item,
                    'name' => $warehouse->name,
                    'description' => $warehouse->description,
                    'created_at' => $this->formatDate($warehouse->created_at),
                    'updated_at' => $this->formatDate($warehouse->updated_at),
                    'deleted_at' => $this->formatDate($warehouse->deleted_at),
                    'settings' => $warehouse->settings,
                    'headquarters' => $warehouse->headquarters,                ];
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
