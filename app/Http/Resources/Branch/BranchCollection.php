<?php

namespace App\Http\Resources\Branch;

use App\Support\AuditResolver;
use App\Models\City;
use App\Services\LocationService;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class BranchCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\Branch::class, $this->collection->pluck('id')->all());

        return [
            'branches' => $this->collection->map(function ($item) use ($audited) {
                return [
                    'id' => $item->id,
                    'has_audits' => isset($audited[$item->id]),
                    'code' => $item->code,
                    'name' => $item->name,
                    'address' => $item->address,
                    'latitude' => $item->latitude,
                    'longitude' => $item->longitude,
                    'has_impulse' => $item->has_impulse,
                    'has_display' => $item->has_display,
                    'neighborhood' => $item->neighborhood,
                    'phone' => $item->phone,
                    'email' => $item->email,
                    'created_at' => $this->formatDate($item->created_at),
                    'updated_at' => $this->formatDate($item->updated_at),
                    'deleted_at' => $this->formatDate($item->deleted_at),
                    'location_type' => array_search($item->location_type, LocationService::LOCATION_TYPES, true) ?: null,
                    'location' => $item->location instanceof City
                        ? $item->location->setRelation('zone', $item->location->zone?->first())->setRelation('subzone', $item->location->subzone?->first())
                        : $item->location,
                    'company' => $item->company,
                    'phone_country' => $item->phone_country,
                    'range' => $item->range->first(),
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
