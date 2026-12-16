<?php

namespace App\Support\NotificationEvents\Movement;

class StatusChange extends MovementEventHandler
{
    /**
     * Un envío cambia de estado (aprobado, rechazado o cancelado): el aviso es para los dos procesos, el de origen y el destino.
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
            'values' => [
                'status' => $photo['changes']['status']['new'],
            ],
            'path' => '/movements?movement='.$transfer['root']->id,
            'context' => $transfer['context'] + ['processes' => array_filter([$transfer['origin'], $transfer['destination']])],
        ];
    }
}
