<?php

namespace App\Http\Resources\Zone;

use App\Support\AuditResolver;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class ZoneCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\Zone::class, $this->collection->pluck('id')->all());

        return [
            'zones' => $this->collection->map(function ($zone) use ($audited) {
                return [
                    'id' => $zone->id,
                    'has_audits' => isset($audited[$zone->id]),
                    'item' => $zone->item,
                    'name' => $zone->name,
                    'description' => $zone->description,
                    'created_at' => $this->formatDate($zone->created_at),
                    'updated_at' => $this->formatDate($zone->updated_at),
                    'deleted_at' => $this->formatDate($zone->deleted_at),
                    'settings' => $zone->settings,
                    'subzones' => $zone->subzones,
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
