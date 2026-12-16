<?php

namespace App\Http\Requests\NotificationType;

use App\Models\NotificationEvent;
use App\Models\NotificationType;
use App\Services\NotificationService;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use App\Traits\ModelTypes;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Editar un tipo de notificación enviando solo lo que cambia. Dentro de `settings` viajan sueltos `icon`, `color`, `title` y
 * `message`; `recipients` y `parameters` son listas (si llegan, reemplazan las guardadas completas). El evento, el disparador
 * y las condiciones no se editan aquí.
 */
class NotificationTypeUpdateRequest extends FormRequest
{
    use ModelTypes;

    private const FIELDS = ['icon', 'color', 'title', 'message', 'recipients', 'parameters'];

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
        return ['notification_types.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,item_id,'.NotificationType::ITEM_ID],
            'settings' => ['required', 'array'],
            'settings.icon' => ['sometimes', 'required', 'string', 'regex:/^[A-Z][A-Za-z0-9]{1,39}$/'],
            'settings.color' => ['sometimes', 'required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'settings.title' => ['sometimes', 'required', 'string', 'max:120', 'regex:/^\p{Lu}[^\p{Lu}]*$/u'],
            'settings.message' => ['sometimes', 'required', 'string', 'max:5000'],
            'settings.parameters' => ['sometimes', 'nullable', 'array'],
            'settings.recipients' => ['sometimes', 'required', 'array', 'min:1'],
            'settings.recipients.*.model_type' => ['required', 'string', 'distinct', 'in:'.implode(',', array_column($this->getModelTypesFromNotifications(), 'model'))],
            'settings.recipients.*.model_ids' => ['required', 'array', 'min:1'],
            'settings.recipients.*.model_ids.*' => ['required', 'integer', 'min:1'],
            'settings.recipients.*.by_process' => ['required', 'boolean'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $sent = array_values(array_filter(self::FIELDS, fn (string $field) => $this->has("settings.{$field}")));

            if (! $sent) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            $notification_type = NotificationType::find($this->route('id'));

            if (! $notification_type || $validator->errors()->isNotEmpty()) {
                return;
            }

            $trigger = collect(NotificationEvent::key((string) ($notification_type->settings->event ?? ''))->first()?->settings->triggers ?? [])->firstWhere('key', $notification_type->settings->trigger ?? null);

            // Parámetros numéricos que declara el disparador (por ejemplo los días sin movimiento): si llegan, son obligatorios
            $parameters = [];

            if ($this->has('settings.parameters')) {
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
            }

            foreach ($this->input('settings.recipients', []) as $index => $recipient) {
                $ids = array_values(array_unique($recipient['model_ids']));
                $query = $recipient['model_type']::query();

                if (in_array(SoftDeletes::class, class_uses_recursive($recipient['model_type']))) {
                    $query->withTrashed();
                }

                if ($query->whereKey($ids)->count() !== count($ids)) {
                    $validator->errors()->add("settings.recipients.$index.model_ids", 'Alguno de los registros elegidos no existe.');
                }
            }

            $html = $this->input('settings.message');
            $service = app(NotificationService::class);

            if ($this->has('settings.message')) {
                $types = [];
                $allowed = [];

                foreach ($notification_type->resolvedVariables() as $tab) {
                    foreach ($tab->groups ?? [] as $group) {
                        foreach ($group->fields ?? [] as $field) {
                            $types[$field->key] = $field->type ?? 'text';
                            $allowed[$field->key] = $field->formats ?? null;
                        }
                    }
                }

                $formats = collect(NotificationService::formats())->map(fn ($options) => array_column($options, 'value'));

                preg_match_all('/<span\b[^>]*data-variable="([^"]*)"[^>]*>/', $html, $variables, PREG_SET_ORDER);

                foreach ($variables as [$tag, $key]) {
                    if (! isset($types[$key])) {
                        $validator->errors()->add('settings.message', 'El mensaje usa una variable que no existe para este tipo de notificación.');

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
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->unchanged($notification_type, $sent, $parameters, $service)) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');

                return;
            }

            // Cada alerta es única: el título y el mensaje no se repiten en otra alerta
            $normalize = fn ($text) => mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $text)));
            $message = $this->has('settings.message') ? $service->clean($html) : null;

            foreach (NotificationType::where('id', '!=', $notification_type->id)->get() as $alert) {
                if ($this->has('settings.title') && $normalize($alert->settings->title ?? '') === $normalize($this->input('settings.title'))) {
                    $validator->errors()->add('settings.title', 'Ya existe una alerta con este título.');
                }

                if ($message !== null && $normalize(html_entity_decode(strip_tags($alert->settings->message ?? ''))) === $normalize(html_entity_decode(strip_tags($message)))) {
                    $validator->errors()->add('settings.message', 'Ya existe una alerta con este mensaje.');
                }
            }
        });
    }

    /**
     * ¿Lo enviado es igual a lo guardado? Los destinatarios se comparan en sus dos formas: el tipo y «exige el proceso del
     * evento» (en `settings`) y los registros elegidos (en relaciones).
     */
    private function unchanged(NotificationType $notification_type, array $sent, array $parameters, NotificationService $service): bool
    {
        $settings = (array) $notification_type->settings;
        $stored = ['icon' => $settings['icon'] ?? null, 'color' => $settings['color'] ?? null, 'title' => $settings['title'] ?? null, 'message' => $settings['message'] ?? null];
        $input = [];

        foreach (['icon', 'color', 'title'] as $field) {
            if (in_array($field, $sent, true)) {
                $input[$field] = $this->input("settings.{$field}");
            }
        }

        if (in_array('message', $sent, true)) {
            $input['message'] = $service->clean($this->input('settings.message'));
        }

        if (in_array('parameters', $sent, true)) {
            $input['parameters'] = $parameters;
            $stored['parameters'] = array_intersect_key((array) ($settings['parameters'] ?? []), $parameters);
        }

        if (in_array('recipients', $sent, true)) {
            $input['recipients'] = collect($this->array('settings.recipients'))->map(fn ($recipient) => [
                'model_type' => $recipient['model_type'],
                'by_process' => (bool) $recipient['by_process'],
                'model_ids' => array_map('intval', array_values(array_unique($recipient['model_ids']))),
            ])->all();

            $by_process = collect($settings['recipients'] ?? [])->mapWithKeys(fn ($recipient) => [((array) $recipient)['model_type'] => (bool) ((array) $recipient)['by_process']]);
            $stored['recipients'] = collect($this->getModelTypesFromNotifications())
                ->filter(fn ($config) => $by_process->has($config['model']))
                ->map(fn ($config) => [
                    'model_type' => $config['model'],
                    'by_process' => $by_process[$config['model']],
                    'model_ids' => $notification_type->related($config['model'])->pluck('id')->map(fn ($id) => (int) $id)->all(),
                ])->values()->all();
        }

        return app(PartialUpdateService::class)->unchanged(null, $input, $stored + array_fill_keys(array_keys($input), null));
    }

    public function messages(): array
    {
        return [
            'settings.icon.regex' => 'El icono no es válido.',
            'settings.color.regex' => 'Debe ser un color en formato #RRGGBB.',
            'settings.title.regex' => 'El título debe empezar con mayúscula y el resto ir en minúsculas.',
            'settings.recipients.required' => 'Agregue al menos un destinatario.',
            'settings.recipients.min' => 'Agregue al menos un destinatario.',
            'settings.recipients.*.model_type.distinct' => 'Este modelo ya está en otra fila de destinatarios.',
            'settings.recipients.*.model_ids.min' => 'Seleccione al menos un registro.',
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del tipo de notificación',
            'settings' => 'Configuración',
            'settings.icon' => 'Icono',
            'settings.color' => 'Color',
            'settings.title' => 'Título',
            'settings.message' => 'Mensaje',
            'settings.recipients' => 'Destinatarios',
            'settings.parameters.days' => 'Días sin movimiento',
            'settings.recipients.*.model_type' => 'Modelo del destinatario',
            'settings.recipients.*.model_ids' => 'Registros del destinatario',
            'settings.recipients.*.model_ids.*' => 'Registro del destinatario',
            'settings.recipients.*.by_process' => 'Exige el proceso del evento',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
