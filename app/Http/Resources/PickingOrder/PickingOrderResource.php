<?php

namespace App\Http\Resources\PickingOrder;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class PickingOrderResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'picking_order' => [
                'id' => $this->id,
                'uuid' => $this->uuid,
                'dispatch_order_id' => $this->dispatch_order_id,
                'status' => $this->status,
                'created_at' => $this->formatDate($this->created_at),
                'created_by' => $this->created_by,
                'approved_by' => $this->approved_audit?->user,
                'approved_at' => $this->formatDate($this->approved_audit?->created_at),
                'cancelled_by' => $this->cancelled_audit?->user,
                'cancelled_at' => $this->formatDate($this->cancelled_audit?->created_at),
                // ¿Lo contado es igual a lo filtrado en todas las tallas?
                'matches' => $this->details->every(fn ($detail) => $detail->quantities->every(fn ($row) => $row->quantity === $row->expected)),
                'details' => $this->details,
                'dispatch_order' => $this->dispatch_order,
            ],
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }
}
