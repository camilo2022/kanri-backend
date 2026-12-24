<?php

namespace App\Http\Resources\OrderDetail;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderDetailResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'order_detail' => [
                'id' => $this->id,
                'order_id' => $this->order_id,
                'product_id' => $this->product_id,
                'warehouse_id' => $this->warehouse_id,
                'status' => $this->status,
                'created_at' => $this->formatDate($this->created_at),
                'updated_at' => $this->formatDate($this->updated_at),
                'created_by' => $this->created_audit?->user,
                'managed_by' => $this->status_audit?->user,
                'managed_at' => $this->formatDate($this->status_audit?->created_at),
                'order' => $this->order,
                'product' => $this->product,
                'warehouse' => $this->warehouse,
                'quantities' => $this->quantities,
            ],
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }
}
