<?php

namespace App\Http\Resources\Bank;

use Carbon\Carbon;
use App\Support\AuditResolver;
use Illuminate\Http\Resources\Json\ResourceCollection;

class BankCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\Bank::class, $this->collection->pluck('id')->all());
        return [
            'banks' => $this->collection->map(function ($bank) use ($audited) {
                return [
                    'id' => $bank->id,
                    'has_audits' => isset($audited[$bank->id]),
                    'item_id' => $bank->item_id,
                    'name' => $bank->name,
                    'description' => $bank->description,
                    'created_at' => $this->formatDate($bank->created_at),
                    'updated_at' => $this->formatDate($bank->updated_at),
                    'deleted_at' => $this->formatDate($bank->deleted_at),
                    'settings' => $bank->settings,
                    'item' => $bank->item,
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
