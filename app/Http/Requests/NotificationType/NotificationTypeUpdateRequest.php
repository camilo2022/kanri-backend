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

class NotificationTypeUpdateRequest extends FormRequest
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
        return ['notification_types.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,item_id,'.NotificationType::ITEM_ID],
            'settings' => ['required', 'array'],
            'settings.icon' => ['required', 'string', 'regex:/^[A-Z][A-Za-z0-9]{1,39}$/'],
            'settings.color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'settings.title' => ['required', 'string', 'max:120', 'regex:/^\p{Lu}[^\p{Lu}]*$/u'],
            'settings.message' => ['required', 'string', 'max:5000'],
            'settings.parameters' => ['nullable', 'array'],
            'settings.recipients' => ['required', 'array', 'min:1'],
            'settings.recipients.*.model_type' => ['required', 'string', 'distinct', 'in:'.implode(',', array_column($this->getModelTypesFromNotifications(), 'model'))],
            'settings.recipients.*.model_ids' => ['required', 'array', 'min:1'],
            'settings.recipients.*.model_ids.*' => ['required', 'integer', 'min:1'],
            'settings.recipients.*.by_process' => ['required', 'boolean'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $notification_type = NotificationType::find($this->route('id'));

            if (! $notification_type || $validator->errors()->isNotEmpty()) {
                return;
            }

            $trigger = collect(NotificationEvent::key((string) ($notification_type->settings->event ?? ''))->first()?->settings->triggers ?? [])->firstWhere('key', $notification_type->settings->trigger ?? null);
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
            $html = $this->input('settings.message');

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

            // Cada alerta es única: el título y el mensaje no se repiten en otra alerta
            $normalize = fn ($text) => mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $text)));
            $message = app(NotificationService::class)->clean($html);

            foreach (NotificationType::where('id', '!=', $notification_type->id)->get() as $alert) {
                if ($normalize($alert->settings->title ?? '') === $normalize($this->input('settings.title'))) {
                    $validator->errors()->add('settings.title', 'Ya existe una alerta con este título.');
                }

                if ($normalize(html_entity_decode(strip_tags($alert->settings->message ?? ''))) === $normalize(html_entity_decode(strip_tags($message)))) {
                    $validator->errors()->add('settings.message', 'Ya existe una alerta con este mensaje.');
                }
            }
        });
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
