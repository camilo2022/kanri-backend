<?php

namespace App\Http\Resources\NotificationType;

use App\Models\NotificationEvent;
use App\Models\User;
use App\Services\NotificationService;
use App\Traits\ModelTypes;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationTypeResource extends JsonResource
{
    use ModelTypes;

    public function toArray($request)
    {
        $withTrashed = fn ($query, string $model) => in_array(SoftDeletes::class, class_uses_recursive($model)) ? $query->withTrashed() : $query;

        $recipients = collect($this->getModelTypesFromNotifications())
            ->mapWithKeys(function ($config, $key) use ($withTrashed) {
                $query = $withTrashed($this->related($config['model']), $config['model']);

                return [$key => ($config['model'] === User::class ? $query->with(['employee' => ['person']]) : $query)->get()];
            })
            ->all();

        return [
            'notification_type' => [
                'id' => $this->id,
                'item_id' => $this->item_id,
                'name' => $this->name,
                'description' => $this->description,
                'settings' => (object) array_merge((array) $this->settings, ['variables' => $this->resolvedVariables()]),
                'created_at' => $this->formatDate($this->created_at),
                'updated_at' => $this->formatDate($this->updated_at),
                'deleted_at' => $this->formatDate($this->deleted_at),
                'item' => $this->item,
                'trigger' => $this->trigger(),
                'recipients' => $recipients,
            ],
            'model_types' => $this->getModelTypesFromNotifications(),
            'formats' => NotificationService::formats(),
        ];
    }

    protected function trigger(): ?array
    {
        $trigger = collect(NotificationEvent::key((string) ($this->settings->event ?? ''))->first()?->settings->triggers ?? [])->firstWhere('key', $this->settings->trigger ?? null);

        return $trigger ? ['key' => $trigger->key, 'label' => $trigger->label, 'parameters' => $trigger->parameters ?? []] : null;
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }
}
