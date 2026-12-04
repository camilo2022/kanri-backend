<?php

namespace App\Support\NotificationEvents\Movement;

use App\Models\Movement;
use App\Models\MovementDetail;
use App\Support\NotificationEvents\NotificationEventHandler;

abstract class MovementEventHandler extends NotificationEventHandler
{
    /**
     * Un traslado entre procesos es un detalle del movimiento destino cuyo origen es otro movimiento (los ingresos de
     * productividad no son traslados). Devuelve el contexto común de las alertas: el movimiento (unidades, proceso de
     * origen y de destino, estado y observación), la orden, la ficha técnica, la referencia (código del producto y lote)
     * y quien hizo la acción.
     */
    protected function transfer(array $photo, MovementDetail $movement_detail): array
    {
        $destination = $movement_detail->movement;
        $origin = $movement_detail->model;
        $production_order = $destination->production_order_detail?->production_order;
        $technical_sheet = $production_order?->technical_sheet;

        return [
            'root' => $destination,
            'origin' => $origin->model,
            'destination' => $destination->model,
            'context' => [
                'movement' => [
                    'units' => $movement_detail->movement_detail_quantities->sum('quantity'),
                    'origin_process' => $origin->model?->name,
                    'destination_process' => $destination->model?->name,
                    'status' => $movement_detail->status,
                    'observation' => $movement_detail->observation,
                ],
                'production_order' => $production_order,
                'technical_sheet' => $technical_sheet,
                'reference' => collect([$technical_sheet?->product?->code, $production_order?->cut])->filter()->implode('-'),
                'user' => $this->actor($photo),
            ],
        ];
    }

    protected function movementDetail(array $photo): ?MovementDetail
    {
        $movement_detail = MovementDetail::with([
            'movement' => ['model', 'production_order_detail' => ['production_order' => ['technical_sheet' => ['product']]]],
            'movement_detail_quantities',
        ])->find($photo['id']);

        if (! $movement_detail || $movement_detail->model_type !== Movement::class) {
            return null;
        }

        $movement_detail->model->load('model');

        return $movement_detail;
    }
}
