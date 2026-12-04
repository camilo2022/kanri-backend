<?php

namespace App\Support\NotificationEvents\ProductionOrder;

use App\Models\ProductionOrder;
use App\Support\NotificationEvents\NotificationEventHandler;

abstract class ProductionOrderEventHandler extends NotificationEventHandler
{
    /**
     * Contexto común de las alertas de la orden: la orden, su ficha técnica, la referencia (código del producto y lote,
     * por ejemplo ZA462046-A) y quien hizo la acción.
     */
    protected function orderContext(ProductionOrder $production_order, array $photo): array
    {
        $technical_sheet = $production_order->technical_sheet;

        return [
            'production_order' => $production_order,
            'technical_sheet' => $technical_sheet,
            'reference' => collect([$technical_sheet?->product?->code, $production_order->cut])->filter()->implode('-'),
            'user' => $this->actor($photo),
        ];
    }
}
