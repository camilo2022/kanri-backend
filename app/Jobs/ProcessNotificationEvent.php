<?php

namespace App\Jobs;

use App\Models\NotificationEvent;
use App\Models\NotificationType;
use App\Services\NotificationService;
use App\Support\NotificationConditionEvaluator;
use App\Support\NotificationEvents\ProductionOrder\Created as ProductionOrderCreated;
use App\Support\NotificationEvents\ProductionOrder\Scheduled as ProductionOrderScheduled;
use App\Support\NotificationEvents\ProductionOrder\StatusChange as ProductionOrderStatusChange;
use App\Support\NotificationEvents\TechnicalSheet\Created;
use App\Support\NotificationEvents\TechnicalSheet\DetailStatusChange;
use App\Support\NotificationEvents\TechnicalSheet\StatusChange;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessNotificationEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /**
     * Clase que resuelve cada disparador, por `entidad.disparador`: calcula los valores de sus campos y el contexto del mensaje.
     */
    public const HANDLERS = [
        'technical_sheet.created' => Created::class,
        'technical_sheet.status_change' => StatusChange::class,
        'technical_sheet.detail_status_change' => DetailStatusChange::class,
        'production_order.created' => ProductionOrderCreated::class,
        'production_order.status_change' => ProductionOrderStatusChange::class,
        'production_order.scheduled' => ProductionOrderScheduled::class,
    ];

    public function __construct(public array $photo) {}

    /**
     * Busca los disparadores que escuchan el modelo y el método del observer de la foto, descarta los que vigilan un campo
     * que no cambió y, por cada alerta activa del disparador cuyas condiciones se cumplen, manda la notificación.
     */
    public function handle(NotificationService $notification_service): void
    {
        foreach (NotificationEvent::get() as $event) {
            foreach ($event->settings->triggers as $trigger) {
                if ($trigger->model !== $this->photo['model'] || ! in_array($this->photo['observer'], (array) $trigger->observer, true)) {
                    continue;
                }

                if ($this->photo['observer'] === 'updated' && ! empty($trigger->watch) && ! array_intersect($trigger->watch, array_keys($this->photo['changes']))) {
                    continue;
                }

                $handler = self::HANDLERS[$event->settings->key.'.'.$trigger->key] ?? null;
                $resolved = $handler ? app($handler)->resolve($this->photo) : null;

                if (! $resolved) {
                    continue;
                }

                $alerts = NotificationType::event($event->settings->key)->trigger($trigger->key)->get()
                    ->filter(fn ($alert) => ($alert->settings->active ?? true)
                        && NotificationConditionEvaluator::passes($alert->settings->conditions ?? [], $resolved['values']));

                foreach ($alerts as $alert) {
                    $notification_service->notify($alert, $resolved['context'], $resolved['root'], $this->photo['actor_id']);
                }
            }
        }
    }
}
