<?php

namespace App\Http\Requests\Trademark;

use App\Models\Trademark;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class TrademarkSettingRequest extends FormRequest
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
        return ['trademarks.settings'];
    }

    public function rules()
    {
        return [
            'id' => ['required', 'exists:subitems,id,item_id,'.Trademark::ITEM_ID],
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

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            foreach ($this->input('settings.validations', []) as $i => $v) {
                $regex = $v['regex'] ?? null;
                if (! is_string($regex) || @preg_match($regex, '') === false) {
                    $validator->errors()->add(
                        "settings.validations.$i.regex",
                        'Debe ser una expresión regular válida.'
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
                    $first = $seen[$regex] + 1;
                    $validator->errors()->add(
                        "settings.validations.$i.regex",
                        "Ya ha sido tomado en la validación n° {$first}."
                    );
                } else {
                    $seen[$regex] = $i;
                }
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }

    protected function passedValidation()
    {
        $settings = (array) (Trademark::find($this->route('id'))?->settings ?? []);
        $this->merge(['settings' => array_merge($settings, ['validations' => $this->input('settings.validations')])]);
    }
}
