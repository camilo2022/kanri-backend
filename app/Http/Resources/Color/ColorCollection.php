<?php

namespace App\Http\Resources\Color;

use Carbon\Carbon;
use App\Support\AuditResolver;
use Illuminate\Http\Resources\Json\ResourceCollection;

class ColorCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\Color::class, $this->collection->pluck('id')->all());
        return [
            'colors' => $this->collection->map(function ($color) use ($audited) {
                return [
                    'id' => $color->id,
                    'has_audits' => isset($audited[$color->id]),
                    'item_id' => $color->item_id,
                    'name' => $color->name,
                    'description' => $color->description,
                    'created_at' => $this->formatDate($color->created_at),
                    'updated_at' => $this->formatDate($color->updated_at),
                    'deleted_at' => $this->formatDate($color->deleted_at),
                    'settings' => $color->settings,
                    'item' => $color->item,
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
