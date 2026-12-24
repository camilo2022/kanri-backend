<?php

namespace App\Http\Resources\DispatchOrder;

use App\Support\AuditResolver;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class DispatchOrderCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\DispatchOrder::class, $this->collection->pluck('id')->all());

        return [
            'dispatch_orders' => $this->collection->map(function ($item) use ($audited) {
                return [
                    'id' => $item->id,
                    'uuid' => $item->uuid,
                    'pdf_url' => $item->pdfUrl(),
                    'has_audits' => isset($audited[$item->id]),
                    'headquarter_id' => $item->headquarter_id,
                    'consecutive' => $item->consecutive,
                    'branch_id' => $item->branch_id,
                    'collection_id' => $item->collection_id,
                    'status' => $item->status,
                    'carrier_id' => $item->carrier_id,
                    'guide' => $item->guide,
                    'settings' => $item->settings,
                    'details_count' => $item->details_count,
                    'created_at' => $this->formatDate($item->created_at),
                    'updated_at' => $this->formatDate($item->updated_at),
                    'created_by' => $item->created_by,
                    'picking_by' => $item->picking_audit?->user,
                    'picking_at' => $this->formatDate($item->picking_audit?->created_at),
                    'packing_by' => $item->packing_audit?->user,
                    'packing_at' => $this->formatDate($item->packing_audit?->created_at),
                    'invoicing_by' => $item->invoicing_audit?->user,
                    'invoicing_at' => $this->formatDate($item->invoicing_audit?->created_at),
                    'invoiced_by' => $item->invoiced_audit?->user,
                    'invoiced_at' => $this->formatDate($item->invoiced_audit?->created_at),
                    'dispatched_by' => $item->dispatched_audit?->user,
                    'dispatched_at' => $this->formatDate($item->dispatched_audit?->created_at),
                    'cancelled_by' => $item->cancelled_audit?->user,
                    'cancelled_at' => $this->formatDate($item->cancelled_audit?->created_at),
                    'branch' => $item->branch,
                    'collection' => $item->collection,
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
