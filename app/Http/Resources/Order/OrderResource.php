<?php

namespace App\Http\Resources\Order;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'order' => [
                'id' => $this->id,
                'uuid' => $this->uuid,
                'headquarter_id' => $this->headquarter_id,
                'consecutive' => $this->consecutive,
                'branch_id' => $this->branch_id,
                'collection_id' => $this->collection_id,
                'visit_id' => $this->visit_id,
                'created_by' => $this->created_by?->id,
                'status_seller' => $this->status_seller,
                'status_managed' => $this->status_managed,
                'dispatch_type' => $this->dispatch_type,
                'dispatch_date' => $this->formatDate($this->dispatch_date, 'Y-m-d'),
                'observation_seller' => $this->observation_seller,
                'observation_managed' => $this->observation_managed,
                'pdf_url' => $this->pdfUrl(),
                'created_at' => $this->formatDate($this->created_at),
                'updated_at' => $this->formatDate($this->updated_at),
                'branch' => $this->branch,
                'creator' => $this->created_by,
                'status_seller_by' => $this->status_seller_audit?->user,
                'status_seller_at' => $this->formatDate($this->status_seller_audit?->created_at),
                'status_managed_by' => $this->status_managed_audit?->user,
                'status_managed_at' => $this->formatDate($this->status_managed_audit?->created_at),
                'details' => $this->details,
            ],
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }
}
