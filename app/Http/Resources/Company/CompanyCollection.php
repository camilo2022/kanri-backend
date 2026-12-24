<?php

namespace App\Http\Resources\Company;

use App\Support\AuditResolver;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class CompanyCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\Company::class, $this->collection->pluck('id')->all());

        return [
            'companies' => $this->collection->map(function ($item) use ($audited) {
                return [
                    'id' => $item->id,
                    'has_audits' => isset($audited[$item->id]),
                    'name' => $item->name,
                    'document' => $item->document,
                    'email' => $item->email,
                    'phone' => $item->phone,
                    'created_at' => $this->formatDate($item->created_at),
                    'updated_at' => $this->formatDate($item->updated_at),
                    'deleted_at' => $this->formatDate($item->deleted_at),
                    'customer' => $item->customer,
                    'document_type' => $item->document_type,
                    'phone_country' => $item->phone_country,
                    'level' => $item->level->first(),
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
