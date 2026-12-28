<?php

namespace App\Http\Resources\Order;

use App\Support\AuditResolver;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class OrderCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\Order::class, $this->collection->pluck('id')->all());

        return [
            'orders' => $this->collection->map(function ($item) use ($audited) {
                return [
                    'id' => $item->id,
                    'has_audits' => isset($audited[$item->id]),
                    'headquarter_id' => $item->headquarter_id,
                    'consecutive' => $item->consecutive,
                    'branch_id' => $item->branch_id,
                    'collection_id' => $item->collection_id,
                    'visit_id' => $item->visit_id,
                    'created_by' => $item->created_by?->id,
                    'status_seller' => $item->status_seller,
                    'status_managed' => $item->status_managed,
                    'dispatch_type' => $item->dispatch_type,
                    'dispatch_date' => $this->formatDate($item->dispatch_date, 'Y-m-d'),
                    'observation_seller' => $item->observation_seller,
                    'observation_managed' => $item->observation_managed,
                    'details_count' => $item->details_count,
                    // Unidades de todas las referencias, en cualquier estado
                    'units' => (int) $item->quantities_sum_quantity,
                    'created_at' => $this->formatDate($item->created_at),
                    'updated_at' => $this->formatDate($item->updated_at),
                    'pdf_url' => $item->pdfUrl(),
                    'branch' => $item->branch,
                    'creator' => $item->created_by,
                    'status_managed_by' => $item->status_managed_audit?->user,
                    'details' => $item->details,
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
