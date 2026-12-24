<?php

namespace App\Http\Requests\Bank;

use App\Models\AccountType;
use App\Models\Bank;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class BankSettingRequest extends FormRequest
{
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
        return ['banks.settings'];
    }

    public function rules(): array
    {
        return [
            'settings' => ['required', 'array'],
            'settings.validations' => ['present', 'array'],
            'settings.validations.*' => ['required', 'array'],
            'settings.validations.*.account_type_id' => ['required', 'integer', 'distinct', 'exists:subitems,id,item_id,'.AccountType::ITEM_ID],
            'settings.validations.*.regex' => ['required', 'string', 'max:255'],
            'settings.validations.*.message' => ['required', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        $attributes = [];
        $validations = $this->input('settings.validations');

        foreach (is_array($validations) ? $validations : [] as $i => $v) {
            $attributes["settings.validations.$i.account_type_id"] = 'Tipo de cuenta';
            $attributes["settings.validations.$i.regex"] = 'Expresión regular';
            $attributes["settings.validations.$i.message"] = 'Mensaje';
        }

        return [
            'settings' => 'Configuraciones',
            'settings.validations' => 'Validaciones',
            ...$attributes,
        ];
    }

    public function withValidator($validator)
    {
        // Un regex mal escrito impediría registrar cualquier cuenta del banco: se prueba antes de guardarlo
        $validator->after(function ($validator) {
            $stored = collect(data_get(Bank::withTrashed()->find($this->route('id'))?->settings, 'validations', []))->pluck('account_type_id')->map(fn ($id) => (int) $id);

            foreach ($this->input('settings.validations', []) as $i => $v) {
                if (is_numeric($v['account_type_id'] ?? null) && ! $stored->contains((int) $v['account_type_id']) && ! $validator->errors()->has("settings.validations.$i.account_type_id")
                    && AccountType::onlyTrashed()->whereKey($v['account_type_id'])->exists()) {
                    $validator->errors()->add("settings.validations.$i.account_type_id", __('validation.exists'));
                }

                $regex = $v['regex'] ?? null;
                if (blank($regex)) {
                    continue;
                }

                if (! is_string($regex) || @preg_match($regex, '') === false) {
                    $validator->errors()->add("settings.validations.$i.regex", 'Debe ser una expresión regular válida, con delimitadores (por ejemplo /^\d{11}$/).');
                }
            }

            if ($validator->errors()->isEmpty() && $this->unchanged()) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    /**
     * Las reglas enviadas son las mismas que ya tiene el banco.
     */
    private function unchanged(): bool
    {
        $normalize = fn ($validations) => collect($validations)
            ->map(fn ($rule) => [(int) data_get($rule, 'account_type_id'), (string) data_get($rule, 'regex'), (string) data_get($rule, 'message')])
            ->sortBy(0)
            ->values()
            ->all();

        return $normalize($this->input('settings.validations', [])) === $normalize(data_get(Bank::withTrashed()->find($this->route('id'))?->settings, 'validations', []));
    }

    protected function passedValidation()
    {
        // Cada fila es un tipo de cuenta que el banco maneja; se guarda solo lo que la regla necesita
        $validations = collect($this->input('settings.validations', []))
            ->map(fn ($v) => ['account_type_id' => (int) $v['account_type_id'], 'regex' => $v['regex'], 'message' => $v['message']])
            ->values()
            ->all();

        $this->merge(['settings' => ['validations' => $validations]]);
    }
}
