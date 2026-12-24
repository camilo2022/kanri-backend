<?php

namespace App\Http\Resources\Enterprise;

use App\Support\AuditResolver;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class EnterpriseCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\Enterprise::class, $this->collection->pluck('id')->all());

        return [
            'enterprises' => $this->collection->map(function ($item) use ($audited) {
                return [
                    'id' => $item->id,
                    'has_audits' => isset($audited[$item->id]),
                    'document' => $item->document,
                    'name' => $item->name,
                    'trade_name' => $item->trade_name,
                    'email' => $item->email,
                    'address' => $item->address,
                    'neighborhood' => $item->neighborhood,
                    'phone_country' => $item->phone_country,
                    'phone' => $item->phone,
                    'created_at' => $this->formatDate($item->created_at),
                    'updated_at' => $this->formatDate($item->updated_at),
                    'deleted_at' => $this->formatDate($item->deleted_at),
                    'document_type' => $item->document_type,
                    'country' => $item->country,
                    'legal_representative' => $item->legal_representative,
                    'logo' => $item->logo,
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
