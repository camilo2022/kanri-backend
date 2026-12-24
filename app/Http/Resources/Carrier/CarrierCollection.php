<?php

namespace App\Http\Resources\Carrier;

use App\Support\AuditResolver;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class CarrierCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\Carrier::class, $this->collection->pluck('id')->all());

        return [
            'carriers' => $this->collection->map(function ($carrier) use ($audited) {
                return [
                    'id' => $carrier->id,
                    'has_audits' => isset($audited[$carrier->id]),
                    'item_id' => $carrier->item_id,
                    'name' => $carrier->name,
                    'description' => $carrier->description,
                    'settings' => $carrier->settings,
                    'logo' => $carrier->logo,
                    'created_at' => $this->formatDate($carrier->created_at),
                    'updated_at' => $this->formatDate($carrier->updated_at),
                    'deleted_at' => $this->formatDate($carrier->deleted_at),
                    'item' => $carrier->item,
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
