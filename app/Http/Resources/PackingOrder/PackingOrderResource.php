<?php

namespace App\Http\Resources\PackingOrder;

use App\Services\PackingOrderService;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class PackingOrderResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'packing_order' => [
                'id' => $this->id,
                'uuid' => $this->uuid,
                'pdf_url' => $this->pdfUrl(),
                'dispatch_order_id' => $this->dispatch_order_id,
                'status' => $this->status,
                'created_at' => $this->formatDate($this->created_at),
                'created_by' => $this->created_by,
                'approved_by' => $this->approved_audit?->user,
                'approved_at' => $this->formatDate($this->approved_audit?->created_at),
                'cancelled_by' => $this->cancelled_audit?->user,
                'cancelled_at' => $this->formatDate($this->cancelled_audit?->created_at),
                'packages_total' => $this->packages->count(),
                'packages' => $this->packages,
                // Lo que falta por empacar de las referencias en empaque (vacío cuando todo está en paquetes)
                'pending' => app(PackingOrderService::class)->pending($this->resource),
                'dispatch_order' => $this->dispatch_order,
            ],
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }
}
