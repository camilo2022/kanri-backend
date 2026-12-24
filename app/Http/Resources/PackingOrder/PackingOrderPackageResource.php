<?php

namespace App\Http\Resources\PackingOrder;

use App\Models\PackingOrderPackage;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class PackingOrderPackageResource extends JsonResource
{
    public function toArray($request)
    {
        $total = PackingOrderPackage::where('packing_order_id', $this->packing_order_id)->count();

        return [
            'package' => [
                'id' => $this->id,
                'packing_order_id' => $this->packing_order_id,
                'package_type_id' => $this->package_type_id,
                'number' => $this->number,
                'total' => $total,
                'label' => "Paquete {$this->number} de {$total}",
                'status' => $this->status,
                'weight' => $this->weight,
                'units' => (int) $this->details->sum('quantity'),
                'created_at' => $this->formatDate($this->created_at),
                'package_type' => $this->package_type,
                'details' => $this->details,
            ],
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }
}
