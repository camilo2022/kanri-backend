<?php

namespace App\Http\Resources\PackingOrder;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class PackingOrderPackageCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $total = $this->collection->count();

        return [
            'packages' => $this->collection->map(function ($package) use ($total) {
                return [
                    'id' => $package->id,
                    'packing_order_id' => $package->packing_order_id,
                    'package_type_id' => $package->package_type_id,
                    'number' => $package->number,
                    'total' => $total,
                    'label' => "Paquete {$package->number} de {$total}",
                    'status' => $package->status,
                    'weight' => $package->weight,
                    'units' => (int) $package->details->sum('quantity'),
                    'created_at' => $this->formatDate($package->created_at),
                    'package_type' => $package->package_type,
                    'details' => $package->details,
                ];
            }),
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }
}
