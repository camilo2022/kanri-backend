<?php

namespace App\Http\Resources\OrderDetail;

use App\Support\AuditResolver;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class OrderDetailCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\OrderDetail::class, $this->collection->pluck('id')->all());

        return [
            'order_details' => $this->collection->map(function ($item) use ($audited) {
                return [
                    'id' => $item->id,
                    'has_audits' => isset($audited[$item->id]),
                    'order_id' => $item->order_id,
                    'product_id' => $item->product_id,
                    'warehouse_id' => $item->warehouse_id,
                    'status' => $item->status,
                    'created_at' => $this->formatDate($item->created_at),
                    'updated_at' => $this->formatDate($item->updated_at),
                    'created_by' => $item->created_audit?->user,
                    'managed_by' => $item->status_audit?->user,
                    'managed_at' => $this->formatDate($item->status_audit?->created_at),
                    'order' => $item->order,
                    'product' => $item->product,
                    'warehouse' => $item->warehouse,
                    'quantities' => $item->quantities,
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
