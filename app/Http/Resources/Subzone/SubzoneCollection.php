<?php

namespace App\Http\Resources\Subzone;

use App\Support\AuditResolver;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class SubzoneCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\Subzone::class, $this->collection->pluck('id')->all());

        return [
            'subzones' => $this->collection->map(function ($subzone) use ($audited) {
                return [
                    'id' => $subzone->id,
                    'has_audits' => isset($audited[$subzone->id]),
                    'item' => $subzone->item,
                    'name' => $subzone->name,
                    'description' => $subzone->description,
                    'created_at' => $this->formatDate($subzone->created_at),
                    'updated_at' => $this->formatDate($subzone->updated_at),
                    'deleted_at' => $this->formatDate($subzone->deleted_at),
                    'settings' => $subzone->settings,
                    'zone' => $subzone->zone,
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
