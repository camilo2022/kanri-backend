<?php

namespace App\Http\Resources\Typification\YokeType;

use Carbon\Carbon;
use App\Support\AuditResolver;
use Illuminate\Http\Resources\Json\ResourceCollection;

class YokeTypeCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\YokeType::class, $this->collection->pluck('id')->all());
        return [
            'yoke_types' => $this->collection->map(function ($yoke_type) use ($audited) {
                return [
                    'id' => $yoke_type->id,
                    'has_audits' => isset($audited[$yoke_type->id]),
                    'item_id' => $yoke_type->item_id,
                    'name' => $yoke_type->name,
                    'description' => $yoke_type->description,
                    'settings' => $yoke_type->settings,
                    'created_at' => $this->formatDate($yoke_type->created_at),
                    'updated_at' => $this->formatDate($yoke_type->updated_at),
                    'deleted_at' => $this->formatDate($yoke_type->deleted_at),
                    'settings' => $yoke_type->settings,
                    'item' => $yoke_type->item,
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
