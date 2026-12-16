<?php

namespace App\Support\NotificationEvents\ProductionOrder;

use App\Models\ProductionOrder;

class Created extends ProductionOrderEventHandler
{
    public function resolve(array $photo): ?array
    {
        $production_order = ProductionOrder::with(['technical_sheet' => ['product']])->find($photo['id']);

        if (! $production_order) {
            return null;
        }

        return [
            'root' => $production_order,
            'values' => [],
            'path' => $this->orderPath($production_order),
            'context' => $this->orderContext($production_order, $photo),
        ];
    }
}
