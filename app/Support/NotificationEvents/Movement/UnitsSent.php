<?php

namespace App\Support\NotificationEvents\Movement;

class UnitsSent extends MovementEventHandler
{
    /**
     * Alguien envía unidades a otro proceso: el aviso es para el proceso de origen.
     */
    public function resolve(array $photo): ?array
    {
        $movement_detail = $this->movementDetail($photo);

        if (! $movement_detail) {
            return null;
        }

        $transfer = $this->transfer($photo, $movement_detail);

        return [
            'root' => $transfer['root'],
            'values' => [],
            'context' => $transfer['context'] + ['process' => $transfer['origin']],
        ];
    }
}
