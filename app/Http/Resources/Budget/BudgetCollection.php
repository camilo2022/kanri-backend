<?php

namespace App\Http\Resources\Budget;

use App\Models\Budget;
use App\Support\AuditResolver;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class BudgetCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(Budget::class, $this->collection->pluck('id')->all());

        return [
            'budgets' => $this->collection->map(function ($item) use ($audited) {
                return [
                    'id' => $item->id,
                    'has_audits' => isset($audited[$item->id]),
                    'collection_id' => $item->collection_id,
                    'branch_id' => $item->branch_id,
                    'employee_id' => $item->employee_id,
                    'trademark_id' => $item->trademark_id,
                    'quantity' => $item->quantity,
                    'created_at' => $this->formatDate($item->created_at),
                    'updated_at' => $this->formatDate($item->updated_at),
                    'deleted_at' => $this->formatDate($item->deleted_at),
                    'collection' => $item->collection,
                    'branch' => $item->branch,
                    'employee' => $item->employee,
                    'trademark' => $item->trademark,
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
