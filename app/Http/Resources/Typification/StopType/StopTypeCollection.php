<?php

namespace App\Http\Resources\Typification\StopType;

use Carbon\Carbon;
use App\Support\AuditResolver;
use Illuminate\Http\Resources\Json\ResourceCollection;

class StopTypeCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\StopType::class, $this->collection->pluck('id')->all());
        return [
            'stop_types' => $this->collection->map(function ($stop_type) use ($audited) {
                return [
                    'id' => $stop_type->id,
                    'has_audits' => isset($audited[$stop_type->id]),
                    'item_id' => $stop_type->item_id,
                    'name' => $stop_type->name,
                    'settings' => $stop_type->settings,
                    'description' => $stop_type->description,
                    'created_at' => $this->formatDate($stop_type->created_at),
                    'updated_at' => $this->formatDate($stop_type->updated_at),
                    'deleted_at' => $this->formatDate($stop_type->deleted_at),
                    'active_stops' => $stop_type->deleted_at ? 0 : $stop_type->stops()->count(),
                    'restorable_stops' => $stop_type->deleted_at ? $stop_type->stops()->onlyTrashed()->where('subitems.deleted_at', $stop_type->deleted_at)->count() : 0,
                    'item' => $stop_type->item,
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
