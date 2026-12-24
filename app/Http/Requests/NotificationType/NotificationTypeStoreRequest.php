<?php

namespace App\Http\Requests\NotificationType;

use App\Models\NotificationEvent;
use App\Models\NotificationType;
use App\Services\NotificationService;
use App\Services\PermissionService;
use App\Traits\ModelTypes;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class NotificationTypeStoreRequest extends FormRequest
{
    use ModelTypes;

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Error de validación.',
            'attributes' => $this->attributes(),
            'errors' => $validator->errors(),
        ], 422));
    }

    public function authorize(): bool
    {
        return app(PermissionService::class)->authorize($this->user(), $this->permissions());
    }

    public function permissions(): array
    {
        return ['notification_types.store'];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'uppercase', 'string', 'min:4', 'max:100', 'unique:subitems,name,NULL,id,item_id,'.NotificationType::ITEM_ID],
            'description' => ['nullable', 'uppercase', 'string', 'max:255', 'unique:subitems,description,NULL,id,item_id,'.NotificationType::ITEM_ID],
            'settings' => ['required', 'array'],
            'settings.event' => ['required', 'string'],
            'settings.trigger' => ['required', 'string'],
            'settings.conditions' => ['nullable', 'array'],
            'settings.parameters' => ['nullable', 'array'],
            'settings.conditions.*.field' => ['required', 'string'],
            'settings.conditions.*.operator' => ['required', 'in:=,!='],
            'settings.conditions.*.value' => ['required', 'string'],
            'settings.icon' => ['required', 'string', 'regex:/^[A-Z][A-Za-z0-9]{1,39}$/'],
            'settings.color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'settings.title' => ['required', 'string', 'max:120', 'regex:/^\p{Lu}[^\p{Lu}]*$/u'],
            'settings.message' => ['required', 'string', 'max:5000'],
            'settings.recipients' => ['required', 'array', 'min:1'],
            'settings.recipients.*.model_type' => ['required', 'string', 'distinct', 'in:'.implode(',', array_column($this->getModelTypesFromNotifications(), 'model'))],
            'settings.recipients.*.model_ids' => ['required', 'array', 'min:1'],
            'settings.recipients.*.model_ids.*' => ['required', 'integer', 'min:1'],
            'settings.recipients.*.by_process' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'Nombre',
            'description' => 'Descripción',
            'settings.event' => 'Evento',
            'settings.trigger' => 'Disparador',
            'settings.conditions' => 'Condiciones',
            'settings.parameters.days' => 'Días sin movimiento',
            'settings.conditions.*.field' => 'Campo de la condición',
            'settings.conditions.*.operator' => 'Operador de la condición',
            'settings.conditions.*.value' => 'Valor de la condición',
            'settings.icon' => 'Icono',
            'settings.color' => 'Color',
            'settings.title' => 'Título',
            'settings.message' => 'Mensaje',
            'settings.recipients' => 'Destinatarios',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->has('settings.event') || $validator->errors()->has('settings.trigger')) {
                return;
            }

            $event = NotificationEvent::key((string) $this->input('settings.event'))->first();

            if (! $event) {
                $validator->errors()->add('settings.event', 'El evento no existe.');

                return;
            }

            $trigger = collect($event->settings->triggers)->firstWhere('key', $this->input('settings.trigger'));

            if (! $trigger) {
                $validator->errors()->add('settings.trigger', 'El disparador no existe en este evento.');

                return;
            }

            $conditions = [];

            foreach ($this->input('settings.conditions', []) as $index => $condition) {
                if (! isset($condition['field'], $condition['value'])) {
                    continue;
                }

                $field = collect($trigger->fields)->firstWhere('key', $condition['field']);

                if (! $field) {
                    $validator->errors()->add("settings.conditions.$index.field", 'El campo no existe en este disparador.');

                    continue;
                }

                $values = array_map(fn ($option) => (string) ($option->value ?? $option), $field->options ?? []);

                if (! in_array($condition['value'], $values, true)) {
                    $validator->errors()->add("settings.conditions.$index.value", 'El valor no es una opción del campo.');
                }

                $conditions[] = $condition['field'].'='.$condition['value'];
            }

            $given_fields = collect($this->input('settings.conditions', []))->pluck('field')->all();

            foreach ($trigger->fields as $field) {
                if (! in_array($field->key, $given_fields, true)) {
                    $validator->errors()->add('settings.conditions', 'Seleccione una opción.');

                    break;
                }
            }

            sort($conditions);

            // Parámetros numéricos que declara el disparador (por ejemplo los días sin movimiento): son obligatorios
            $parameters = [];

            foreach ($trigger->parameters ?? [] as $parameter) {
                $value = $this->input('settings.parameters.'.$parameter->key);
                $minimum = $parameter->min ?? 1;

                if (! is_numeric($value) || (int) $value != $value || (int) $value < $minimum) {
                    $validator->errors()->add('settings.parameters.'.$parameter->key, 'Indique '.mb_strtolower($parameter->label)." (mínimo {$minimum}).");

                    continue;
                }

                $parameters[$parameter->key] = (int) $value;
            }

            ksort($parameters);

            $model_types = array_column($this->getModelTypesFromNotifications(), 'model');

            foreach ($this->input('settings.recipients', []) as $index => $recipient) {
                if (! in_array($recipient['model_type'] ?? null, $model_types, true) || ! is_array($recipient['model_ids'] ?? null)) {
                    continue;
                }

                $ids = array_values(array_unique($recipient['model_ids']));
                $query = $recipient['model_type']::query();

                if (in_array(SoftDeletes::class, class_uses_recursive($recipient['model_type']))) {
                    $query->withTrashed();
                }

                if ($query->whereKey($ids)->count() !== count($ids)) {
                    $validator->errors()->add("settings.recipients.$index.model_ids", 'Alguno de los registros elegidos no existe.');
                }
            }

            $types = [];
            $allowed = [];

            foreach (array_merge($event->settings->variables ?? [], $trigger->variables ?? []) as $tab) {
                foreach ($tab->groups ?? [] as $group) {
                    foreach ($group->fields ?? [] as $field) {
                        $types[$field->key] = $field->type ?? 'text';
                        $allowed[$field->key] = $field->formats ?? null;
                    }
                }
            }

            $formats = collect(NotificationService::formats())->map(fn ($options) => array_column($options, 'value'));
            $html = (string) $this->input('settings.message');

            preg_match_all('/<span\b[^>]*data-variable="([^"]*)"[^>]*>/', $html, $variables, PREG_SET_ORDER);

            foreach ($variables as [$tag, $key]) {
                if (! isset($types[$key])) {
                    $validator->errors()->add('settings.message', 'El mensaje usa una variable que no existe para este disparador.');

                    break;
                }

                if (preg_match('/data-format="([^"]*)"/', $tag, $format) && ! in_array($format[1], $allowed[$key] ?? $formats[$types[$key]] ?? [], true)) {
                    $validator->errors()->add('settings.message', 'El mensaje usa un formato que no corresponde al tipo de dato de una variable.');

                    break;
                }
            }

            if (! $validator->errors()->has('settings.message') && trim(html_entity_decode(strip_tags($html))) === '' && $variables === []) {
                $validator->errors()->add('settings.message', 'Escriba el mensaje.');
            }

            // Cada alerta es única: el mismo disparador con las mismas condiciones, el título y el mensaje no se repiten. Un
            // disparador con opciones admite varias alertas mientras cada una use una opción distinta
            $normalize = fn ($text) => mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $text)));
            $title = $normalize($this->input('settings.title'));
            $message = $normalize(html_entity_decode(strip_tags(app(NotificationService::class)->clean($html))));

            $option_missing = count($conditions) < count($trigger->fields ?? []);

            foreach (NotificationType::get() as $alert) {
                $alert_conditions = collect($alert->settings->conditions ?? [])->map(fn ($condition) => $condition->field.'='.$condition->value)->sort()->values()->all();

                if (! $option_missing && ($alert->settings->event ?? null) === $event->settings->key && ($alert->settings->trigger ?? null) === $trigger->key && $alert_conditions === $conditions && $this->parametersOf($alert) === $parameters) {
                    $validator->errors()->add('settings.trigger', 'Ya existe una alerta con este disparador y esta opción.');

                    if ($conditions !== []) {
                        $validator->errors()->add('settings.conditions', 'Ya existe una alerta con esta opción para este disparador.');
                    }
                }

                if ($title !== '' && $normalize($alert->settings->title ?? '') === $title) {
                    $validator->errors()->add('settings.title', __('validation.unique'));
                }

                if ($message !== '' && $normalize(html_entity_decode(strip_tags($alert->settings->message ?? ''))) === $message) {
                    $validator->errors()->add('settings.message', __('validation.unique'));
                }
            }
        });
    }

    private function parametersOf($alert): array
    {
        $parameters = array_map('intval', (array) ($alert->settings->parameters ?? []));
        ksort($parameters);

        return $parameters;
    }

    public function messages(): array
    {
        return [
            'settings.icon.regex' => 'El icono no es válido.',
            'settings.color.regex' => 'Debe ser un color en formato #RRGGBB.',
            'settings.title.regex' => 'El título debe empezar con mayúscula y el resto ir en minúsculas.',
            'settings.recipients.min' => 'Agregue al menos un destinatario.',
            'settings.recipients.*.model_type.distinct' => 'Este modelo ya está en otra fila de destinatarios.',
            'settings.recipients.*.model_ids.min' => 'Seleccione al menos un registro.',
        ];
    }
}
