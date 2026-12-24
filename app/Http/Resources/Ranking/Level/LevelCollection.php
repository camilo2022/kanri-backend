<?php

namespace App\Http\Resources\Ranking\Level;

use App\Support\AuditResolver;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class LevelCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\Level::class, $this->collection->pluck('id')->all());

        return [
            'levels' => $this->collection->map(function ($level) use ($audited) {
                return [
                    'id' => $level->id,
                    'has_audits' => isset($audited[$level->id]),
                    'item' => $level->item,
                    'name' => $level->name,
                    'description' => $level->description,
                    'created_at' => $this->formatDate($level->created_at),
                    'updated_at' => $this->formatDate($level->updated_at),
                    'deleted_at' => $this->formatDate($level->deleted_at),
                    'settings' => $level->settings,
                    'ranges' => $level->ranges,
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
