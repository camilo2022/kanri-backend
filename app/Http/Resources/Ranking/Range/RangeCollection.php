<?php

namespace App\Http\Resources\Ranking\Range;

use App\Support\AuditResolver;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class RangeCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\Range::class, $this->collection->pluck('id')->all());

        return [
            'ranges' => $this->collection->map(function ($range) use ($audited) {
                return [
                    'id' => $range->id,
                    'has_audits' => isset($audited[$range->id]),
                    'item' => $range->item,
                    'name' => $range->name,
                    'description' => $range->description,
                    'created_at' => $this->formatDate($range->created_at),
                    'updated_at' => $this->formatDate($range->updated_at),
                    'deleted_at' => $this->formatDate($range->deleted_at),
                    'settings' => $range->settings,
                    'levels' => $range->levels,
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
