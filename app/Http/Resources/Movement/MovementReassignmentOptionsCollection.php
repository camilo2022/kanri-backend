<?php

namespace App\Http\Resources\Movement;

use Illuminate\Http\Resources\Json\ResourceCollection;

class MovementReassignmentOptionsCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'production_order_details' => $this->collection->map(function ($production_order_detail) {
                return [
                    'id' => $production_order_detail->id,
                    'destination' => $production_order_detail->destination,
                    'model' => [
                        'code' => $production_order_detail->code,
                        'trademark' => ['sizes' => collect($production_order_detail->sizes)->map(fn ($size_id) => ['id' => $size_id])->all()],
                    ],
                    'production_order' => ['cut' => $production_order_detail->cut],
                ];
            }),
        ];
    }
}
