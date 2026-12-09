<?php

namespace App\Support\NotificationEvents\ProductionOrder;

use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\Process;

class Scheduled extends ProductionOrderEventHandler
{
    /**
     * Una orden se programa cuando un proceso suyo recibe fecha (`settings.date` del detalle de la orden): al crearse el
     * detalle ya con fecha, o al cambiar una fecha existente. Si se guarda sin tocar la fecha, o sin fecha, no avisa.
     */
    public function resolve(array $photo): ?array
    {
        $production_order_detail = ProductionOrderDetail::with(['model'])->find($photo['id']);

        if (! $production_order_detail || $production_order_detail->model_type !== Process::class) {
            return null;
        }

        $date = $this->dateOf($production_order_detail->settings);

        if (! $date) {
            return null;
        }

        if ($photo['observer'] === 'updated' && $this->dateOf($photo['changes']['settings']['old'] ?? null) === $date) {
            return null;
        }

        $production_order = ProductionOrder::with(['technical_sheet' => ['product']])->find($production_order_detail->production_order_id);

        if (! $production_order) {
            return null;
        }

        $context = $this->orderContext($production_order, $photo);
        $collection_id = $production_order->technical_sheet?->collection_id;

        return [
            'root' => $production_order,
            'values' => [],
            'path' => $collection_id
                ? '/management/production?collection='.$collection_id.'&search='.urlencode($context['reference'])
                : $this->orderPath($production_order),
            'context' => $context + [
                'process' => $production_order_detail->model,
                'scheduled' => ['date' => $date],
            ],
        ];
    }

    private function dateOf(mixed $settings): ?string
    {
        if (is_string($settings)) {
            $settings = json_decode($settings);
        }

        return data_get($settings, 'date') ?: null;
    }
}
