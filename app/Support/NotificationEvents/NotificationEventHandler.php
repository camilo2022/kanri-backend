<?php

namespace App\Support\NotificationEvents;

use App\Models\User;

abstract class NotificationEventHandler
{
    /**
     * Con la foto del cambio devuelve la raíz del evento (el registro al que se refieren las alertas), los valores de los
     * `fields` del disparador (para las condiciones) y el contexto de las variables del mensaje; `null` si el registro ya
     * no existe.
     *
     * @return array{root: \Illuminate\Database\Eloquent\Model, values: array, context: array}|null
     */
    abstract public function resolve(array $photo): ?array;

    protected function actor(array $photo): ?User
    {
        return $photo['actor_id'] ? User::with(['employee' => ['person', 'position', 'workstation']])->find($photo['actor_id']) : null;
    }
}
