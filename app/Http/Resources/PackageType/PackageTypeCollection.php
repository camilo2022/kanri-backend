<?php

namespace App\Http\Resources\PackageType;

use App\Support\AuditResolver;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class PackageTypeCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\PackageType::class, $this->collection->pluck('id')->all());

        return [
            'package_types' => $this->collection->map(function ($package_type) use ($audited) {
                return [
                    'id' => $package_type->id,
                    'has_audits' => isset($audited[$package_type->id]),
                    'item_id' => $package_type->item_id,
                    'name' => $package_type->name,
                    'description' => $package_type->description,
                    'settings' => $package_type->settings,
                    'created_at' => $this->formatDate($package_type->created_at),
                    'updated_at' => $this->formatDate($package_type->updated_at),
                    'deleted_at' => $this->formatDate($package_type->deleted_at),
                    'item' => $package_type->item,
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
