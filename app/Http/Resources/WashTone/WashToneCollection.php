<?php

namespace App\Http\Resources\WashTone;

use Carbon\Carbon;
use App\Support\AuditResolver;
use Illuminate\Http\Resources\Json\ResourceCollection;

class WashToneCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\WashTone::class, $this->collection->pluck('id')->all());
        return [
            'wash_tones' => $this->collection->map(function ($wash_tone) use ($audited) {
                return [
                    'id' => $wash_tone->id,
                    'has_audits' => isset($audited[$wash_tone->id]),
                    'item_id' => $wash_tone->item_id,
                    'name' => $wash_tone->name,
                    'description' => $wash_tone->description,
                    'created_at' => $this->formatDate($wash_tone->created_at),
                    'updated_at' => $this->formatDate($wash_tone->updated_at),
                    'deleted_at' => $this->formatDate($wash_tone->deleted_at),
                    'settings' => $wash_tone->settings,
                    'item' => $wash_tone->item,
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
