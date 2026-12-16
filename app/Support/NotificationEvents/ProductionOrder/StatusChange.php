<?php

namespace App\Support\NotificationEvents\ProductionOrder;

use App\Models\ProductionOrder;

class StatusChange extends ProductionOrderEventHandler
{
    public function resolve(array $photo): ?array
    {
        $production_order = ProductionOrder::withTrashed()->with(['technical_sheet' => ['product']])->find($photo['id']);

        if (! $production_order) {
            return null;
        }

        return [
            'root' => $production_order,
            'values' => [
                'status' => $photo['changes']['status']['new'],
            ],
            'path' => $this->orderPath($production_order),
            'context' => $this->orderContext($production_order, $photo) + [
                'change' => [
                    'old' => $this->label($photo['changes']['status']['old']),
                    'new' => $this->label($photo['changes']['status']['new']),
                ],
            ],
        ];
    }

    private function label(?string $status): ?string
    {
        return match ($status) {
            ProductionOrder::APPROVED => 'Aprobada',
            ProductionOrder::CANCELLED => 'Cancelada',
            default => $status,
        };
    }
}
