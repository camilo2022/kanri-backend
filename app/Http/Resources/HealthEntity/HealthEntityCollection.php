<?php

namespace App\Http\Resources\HealthEntity;

use Carbon\Carbon;
use App\Support\AuditResolver;
use Illuminate\Http\Resources\Json\ResourceCollection;

class HealthEntityCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\HealthEntity::class, $this->collection->pluck('id')->all());
        return [
            'health_entities' => $this->collection->map(function ($health_entity) use ($audited) {
                return [
                    'id' => $health_entity->id,
                    'has_audits' => isset($audited[$health_entity->id]),
                    'item_id' => $health_entity->item_id,
                    'name' => $health_entity->name,
                    'description' => $health_entity->description,
                    'created_at' => $this->formatDate($health_entity->created_at),
                    'updated_at' => $this->formatDate($health_entity->updated_at),
                    'deleted_at' => $this->formatDate($health_entity->deleted_at),
                    'item' => $health_entity->item,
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
