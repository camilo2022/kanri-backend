<?php

namespace App\Services;

use App\Jobs\ProcessNotificationEvent;
use Illuminate\Database\Eloquent\Model;

class NotificationRecorder
{
    private bool $muted = false;

    /**
     * Toma una foto del cambio dentro del método del observer, porque ahí `getOriginal()` todavía trae el valor anterior, y
     * manda un job a la cola. El job espera a que termine la transacción abierta (si la hay), así un rollback no deja avisos.
     * Un fallo aquí nunca debe romper el guardado del registro.
     */
    public function record(Model $model, string $observer): void
    {
        if ($this->muted) {
            return;
        }

        try {
            $changes = [];

            if ($observer === 'updated') {
                foreach ($model->getChanges() as $field => $new) {
                    $changes[$field] = ['old' => $model->getOriginal($field), 'new' => $new];
                }
            }

            // Al crear un registro, sus hijos (cantidades, detalles) se guardan justo después en la misma petición: se espera
            // unos segundos para que el job los encuentre
            ProcessNotificationEvent::dispatch([
                'model' => $model::class,
                'id' => $model->getKey(),
                'observer' => $observer,
                'changes' => $changes,
                'attributes' => $model->getAttributes(),
                'actor_id' => auth()->id(),
            ])->delay($observer === 'created' ? now()->addSeconds(3) : null)->afterCommit();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Silencia el registro mientras corre $callback (seeders, importaciones, procesos masivos).
     */
    public function mute(callable $callback): mixed
    {
        $this->muted = true;

        try {
            return $callback();
        } finally {
            $this->muted = false;
        }
    }
}
