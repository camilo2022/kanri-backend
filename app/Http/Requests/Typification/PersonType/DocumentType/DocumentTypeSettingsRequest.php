<?php

namespace App\Http\Requests\Typification\PersonType\DocumentType;

use App\Models\DocumentType;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class DocumentTypeSettingsRequest extends FormRequest
{
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Error de validación.',
            'attributes' => $this->attributes(),
            'errors' => $validator->errors(),
        ], 422));
    }

    public function authorize()
    {
        return app(PermissionService::class)->authorize($this->user(), $this->permissions());
    }

    public function permissions(): array
    {
        return ['person_types.document_types.settings'];
    }

    public function rules()
    {
        return [
            'settings' => ['required', 'array'],
            'settings.validations' => ['required', 'array', 'min:1'],
            'settings.validations.*' => ['required', 'array'],
            'settings.validations.*.id' => ['required', 'numeric', 'distinct'],
            'settings.validations.*.regex' => ['required', 'string'],
            'settings.validations.*.message' => ['required', 'string', 'max:255'],
            'settings.validations.*.created_at' => ['required', 'date'],
            'settings.validations.*.updated_at' => ['nullable', 'date'],
            'settings.validations.*.deleted_at' => ['nullable', 'date'],
        ];
    }

    public function attributes()
    {
        $attributes = [];
        $validations = $this->input('settings.validations');

        foreach (is_array($validations) ? $validations : [] as $i => $v) {
            $n = (int) $i + 1;
            $base = "settings.validations.$i";
            $attributes["$base.id"] = "Id (validación n° $n)";
            $attributes["$base.regex"] = "Expresión regular (validación n° $n)";
            $attributes["$base.message"] = "Mensaje (validación n° $n)";
            $attributes["$base.created_at"] = "Fecha de creación (validación n° $n)";
            $attributes["$base.updated_at"] = "Fecha de actualización (validación n° $n)";
            $attributes["$base.deleted_at"] = "Fecha de eliminación (validación n° $n)";
        }

        return [
            'settings' => 'Configuración',
            'settings.validations' => 'Validaciones',
            ...$attributes,
        ];
    }

    /**
     * Las reglas enviadas son las mismas que ya tiene el tipo de documento (sin contar las fechas de actualización).
     */
    private function unchanged(): bool
    {
        $normalize = fn ($validations) => collect($validations)
            ->map(fn ($rule) => [(int) data_get($rule, 'id'), (string) data_get($rule, 'regex'), (string) data_get($rule, 'message'), data_get($rule, 'deleted_at') ? 1 : 0])
            ->sortBy(0)
            ->values()
            ->all();

        $stored = DocumentType::find($this->route('id'))?->settings?->validations ?? [];

        return $normalize($this->input('settings.validations', [])) === $normalize($stored);
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            foreach ($this->input('settings.validations', []) as $i => $v) {
                $regex = $v['regex'] ?? null;
                if (blank($regex)) {
                    continue;
                }
                if (! is_string($regex) || @preg_match($regex, '') === false) {
                    $validator->errors()->add(
                        "settings.validations.$i.regex",
                        'Debe ser una expresión regular válida, entre barras. Ej: /^[0-9]+$/'
                    );
                }
            }
            $seen = [];
            foreach ($this->input('settings.validations', []) as $i => $v) {
                if (! array_key_exists('regex', $v)) {
                    continue;
                }
                $regex = (string) $v['regex'];

                if (isset($seen[$regex])) {
                    $validator->errors()->add("settings.validations.$i.regex", 'Ya está registrado.');
                } else {
                    $seen[$regex] = $i;
                }
            }

            if ($validator->errors()->isEmpty() && $this->unchanged()) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }
}
