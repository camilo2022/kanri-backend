<?php

namespace App\Console\Commands;

use App\Jobs\ProcessNotificationEvent;
use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\NotificationEvent;
use App\Models\NotificationType;
use App\Models\Process;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class NotificationsWithoutMovement extends Command
{
    protected $signature = 'notifications:without-movement';

    protected $description = 'Avisa de las referencias que llevan días sin moverse en un proceso (las alertas del disparador «sin movimiento»)';

    /**
     * Corre todos los días a las 00:00. Una referencia está quieta cuando el movimiento de su proceso (el lote con unidades
     * en ese proceso) no ha recibido ni enviado nada: ni traslados, ni aprobaciones, ni rechazos, ni cancelaciones. Se
     * cuentan días completos desde la última actividad, y se avisa cada día desde que se cumple el umbral de cada alerta.
     * No cuentan los procesos de resguardo ni el último de la cadena (BODEGA): un lote terminado no tiene a dónde pasar.
     */
    public function handle(): int
    {
        $alerts = NotificationType::event(NotificationEvent::MOVEMENT)->trigger('without_movement')->get()
            ->filter(fn ($alert) => ($alert->settings->active ?? true) && (int) data_get($alert->settings, 'parameters.days') > 0);

        if ($alerts->isEmpty()) {
            $this->info('No hay alertas activas de referencia sin movimiento.');

            return self::SUCCESS;
        }

        $minimum_days = $alerts->map(fn ($alert) => (int) data_get($alert->settings, 'parameters.days'))->min();

        $last_incoming = MovementDetail::selectRaw('movement_id AS movement, MAX(GREATEST(created_at, COALESCE(updated_at, created_at))) AS last')
            ->groupBy('movement_id')
            ->pluck('last', 'movement');

        $last_outgoing = MovementDetail::where('model_type', Movement::class)
            ->selectRaw('model_id AS movement, MAX(GREATEST(created_at, COALESCE(updated_at, created_at))) AS last')
            ->groupBy('model_id')
            ->pluck('last', 'movement');

        $dispatched = 0;

        Movement::withStock()
            ->where('model_type', Process::class)
            ->whereNotIn('model_id', Process::holding()->pluck('id')->merge(Process::whereDoesntHave('after_processes')->pluck('id')))
            ->chunkById(500, function ($movements) use ($last_incoming, $last_outgoing, $minimum_days, &$dispatched) {
                foreach ($movements as $movement) {
                    $last = collect([$last_incoming[$movement->id] ?? null, $last_outgoing[$movement->id] ?? null, $movement->created_at])
                        ->filter()
                        ->map(fn ($date) => Carbon::parse($date))
                        ->max();

                    $days = (int) $last->copy()->startOfDay()->diffInDays(today());

                    if ($days < $minimum_days) {
                        continue;
                    }

                    ProcessNotificationEvent::dispatch([
                        'model' => Movement::class,
                        'id' => $movement->id,
                        'observer' => 'schedule',
                        'changes' => [],
                        'attributes' => [],
                        'actor_id' => null,
                        'extra' => ['days' => $days],
                    ]);

                    $dispatched++;
                }
            });

        $this->info("Referencias quietas con aviso en cola: {$dispatched}.");

        return self::SUCCESS;
    }
}
