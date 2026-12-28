<?php

namespace App\Http\Resources\DispatchOrder;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class DispatchOrderResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'dispatch_order' => [
                'id' => $this->id,
                'uuid' => $this->uuid,
                'pdf_url' => $this->pdfUrl(),
                'headquarter_id' => $this->headquarter_id,
                'consecutive' => $this->consecutive,
                'branch_id' => $this->branch_id,
                'collection_id' => $this->collection_id,
                'status' => $this->status,
                'carrier_id' => $this->carrier_id,
                'guide' => $this->guide,
                'settings' => $this->settings,
                'created_at' => $this->formatDate($this->created_at),
                'created_by' => $this->created_by,
                'picking_by' => $this->picking_audit?->user,
                'picking_at' => $this->formatDate($this->picking_audit?->created_at),
                'packing_by' => $this->packing_audit?->user,
                'packing_at' => $this->formatDate($this->packing_audit?->created_at),
                'invoicing_by' => $this->invoicing_audit?->user,
                'invoicing_at' => $this->formatDate($this->invoicing_audit?->created_at),
                'invoiced_by' => $this->invoiced_audit?->user,
                'invoiced_at' => $this->formatDate($this->invoiced_audit?->created_at),
                'dispatched_by' => $this->dispatched_audit?->user,
                'dispatched_at' => $this->formatDate($this->dispatched_audit?->created_at),
                'cancelled_by' => $this->cancelled_audit?->user,
                'cancelled_at' => $this->formatDate($this->cancelled_audit?->created_at),
                'branch' => $this->branch,
                'collection' => $this->collection,
                'carrier' => $this->carrier,
                'details' => $this->details,
                'picking_order' => $this->picking_order,
                'packing_order' => $this->packing_order,
            ],
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }
}
