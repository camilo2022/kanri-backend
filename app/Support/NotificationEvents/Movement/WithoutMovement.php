<?php

namespace App\Support\NotificationEvents\Movement;

use App\Models\Movement;
use App\Support\NotificationEvents\NotificationEventHandler;

class WithoutMovement extends NotificationEventHandler
{
    /**
     * Una referencia lleva días sin moverse en un proceso. Los días los calcula el comando programado y llegan en
     * `extra.days`; cada alerta decide con su propio umbral si avisa. El aviso es para el proceso de ese movimiento.
     */
    public function resolve(array $photo): ?array
    {
        $movement = Movement::with(['model', 'production_order_detail' => ['production_order' => ['technical_sheet' => ['product']]]])->find($photo['id']);

        if (! $movement) {
            return null;
        }

        $production_order = $movement->production_order_detail?->production_order;
        $technical_sheet = $production_order?->technical_sheet;
        $days = (int) ($photo['extra']['days'] ?? 0);

        return [
            'root' => $movement,
            'values' => ['days' => $days],
            'path' => '/movements?movement='.$movement->id,
            'context' => [
                'production_order' => $production_order,
                'technical_sheet' => $technical_sheet,
                'reference' => collect([$technical_sheet?->product?->code, $production_order?->cut])->filter()->implode('-'),
                'process' => $movement->model,
                'idle' => ['days' => $days],
            ],
        ];
    }
}
