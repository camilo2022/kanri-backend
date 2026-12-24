<?php

namespace App\Http\Resources\Filter;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class FilterOrderCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'order_details' => $this->collection->map(fn ($item) => [
                'id' => $item->id,
                'order_id' => $item->order_id,
                'product_id' => $item->product_id,
                'warehouse_id' => $item->warehouse_id,
                'status' => $item->status,
                'order' => [
                    'id' => $item->order->id,
                    'consecutive' => $item->order->consecutive,
                    'status_managed' => $item->order->status_managed,
                    'dispatch_type' => $item->order->dispatch_type,
                    'dispatch_date' => $this->formatDate($item->order->dispatch_date, 'Y-m-d'),
                    'observation_seller' => $item->order->observation_seller,
                    'observation_managed' => $item->order->observation_managed,
                    'created_at' => $this->formatDate($item->order->created_at),
                    'branch' => $item->order->branch,
                ],
                'quantities' => $item->quantities->map(fn ($quantity) => $quantity->only(['size_id', 'quantity']))->values(),
                'total' => (int) $item->quantities->sum('quantity'),
            ])->values(),
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }
}
