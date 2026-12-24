<?php

namespace App\Http\Resources\Typification\Typology;

use Carbon\Carbon;
use App\Support\AuditResolver;
use Illuminate\Http\Resources\Json\ResourceCollection;

class TypologyCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\Typology::class, $this->collection->pluck('id')->all());
        return [
            'typologies' => $this->collection->map(function ($typology) use ($audited) {
                return [
                    'id' => $typology->id,
                    'has_audits' => isset($audited[$typology->id]),
                    'item' => $typology->item,
                    'name' => $typology->name,
                    'description' => $typology->description,
                    'created_at' => $this->formatDate($typology->created_at),
                    'updated_at' => $this->formatDate($typology->updated_at),
                    'deleted_at' => $this->formatDate($typology->deleted_at),
                    'settings' => $typology->settings,
                    'processes' => $typology->processes,
                    'technical_sheet_details' => $typology->technical_sheet_details,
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
