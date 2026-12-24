<?php

namespace App\Http\Resources\NotificationType;

use App\Models\NotificationEvent;
use App\Models\NotificationType;
use App\Support\AuditResolver;
use App\Services\NotificationService;
use App\Traits\ModelTypes;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class NotificationTypeCollection extends ResourceCollection
{
    use ModelTypes;

    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(NotificationType::class, $this->collection->pluck('id')->all());

        return [
            'notification_types' => $this->collection->map(function ($notification_type) use ($audited) {
                return [
                    'id' => $notification_type->id,
                    'has_audits' => isset($audited[$notification_type->id]),
                    'item_id' => $notification_type->item_id,
                    'name' => $notification_type->name,
                    'description' => $notification_type->description,
                    'created_at' => $this->formatDate($notification_type->created_at),
                    'updated_at' => $this->formatDate($notification_type->updated_at),
                    'deleted_at' => $this->formatDate($notification_type->deleted_at),
                    'settings' => $notification_type->settings,
                    'item' => $notification_type->item,
                ];
            }),
            'events' => NotificationEvent::get()->map(fn ($event) => [
                'id' => $event->id,
                'name' => $event->name,
                'settings' => [
                    'key' => $event->settings->key,
                    'label' => $event->settings->label,
                    'variables' => $event->settings->variables,
                    'triggers' => collect($event->settings->triggers)->map(fn ($trigger) => [
                        'key' => $trigger->key,
                        'label' => $trigger->label,
                        'fields' => $trigger->fields,
                        'variables' => $trigger->variables,
                        'parameters' => $trigger->parameters ?? [],
                    ])->all(),
                ],
            ]),
            'model_types' => $this->getModelTypesFromNotifications(),
            'formats' => NotificationService::formats(),
            'meta' => [
                'pagination' => $this->paginationMeta(),
            ],
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }

    protected function paginationMeta()
    {
        return [
            'total' => $this->total(),
            'count' => $this->count(),
            'per_page' => $this->perPage(),
            'current_page' => $this->currentPage(),
            'total_pages' => $this->lastPage(),
        ];
    }
}
