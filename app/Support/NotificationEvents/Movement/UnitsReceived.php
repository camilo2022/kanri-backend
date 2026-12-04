<?php

namespace App\Support\NotificationEvents\Movement;

class UnitsReceived extends MovementEventHandler
{
    /**
     * Alguien envía unidades a otro proceso: el aviso es para el proceso destino, que debe aprobarlas.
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
            'context' => $transfer['context'] + ['process' => $transfer['destination']],
        ];
    }
}
