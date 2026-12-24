<?php

namespace App\Http\Resources\Typification\BootType;

use Carbon\Carbon;
use App\Support\AuditResolver;
use Illuminate\Http\Resources\Json\ResourceCollection;

class BootTypeCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\BootType::class, $this->collection->pluck('id')->all());
        return [
            'boot_types' => $this->collection->map(function ($boot_type) use ($audited) {
                return [
                    'id' => $boot_type->id,
                    'has_audits' => isset($audited[$boot_type->id]),
                    'item_id' => $boot_type->item_id,
                    'name' => $boot_type->name,
                    'description' => $boot_type->description,
                    'created_at' => $this->formatDate($boot_type->created_at),
                    'updated_at' => $this->formatDate($boot_type->updated_at),
                    'deleted_at' => $this->formatDate($boot_type->deleted_at),
                    'settings' => $boot_type->settings,
                    'item' => $boot_type->item,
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
