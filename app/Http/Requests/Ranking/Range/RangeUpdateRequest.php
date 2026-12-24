<?php

namespace App\Http\Requests\Ranking\Range;

use App\Models\Range;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class RangeUpdateRequest extends FormRequest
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
        return ['ranges.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,item_id,'.Range::ITEM_ID],
            'name' => ['sometimes', 'required', 'uppercase', 'string', 'min:1', 'max:50', 'unique:subitems,name,'.$this->route('id').',id,item_id,'.Range::ITEM_ID],
            'description' => ['sometimes', 'required', 'uppercase', 'string', 'max:255'],
            'settings' => ['sometimes', 'required', 'array'],
            'settings.code' => ['required_with:settings', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
            'settings.max_percent' => ['required_with:settings', 'numeric', 'gt:0', 'max:100'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del rango',
            'name' => 'Nombre',
            'description' => 'Descripción',
            'settings' => 'Configuraciones',
            'settings.code' => 'Código',
            'settings.max_percent' => 'Porcentaje acumulado',
        ];
    }

    public function messages(): array
    {
        return [
            'settings.code.regex' => 'El código solo puede tener letras mayúsculas y números.',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $this->hasAny(['name', 'description', 'settings'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $record = Range::find($this->route('id'));

            if (app(PartialUpdateService::class)->unchanged($record, $this->only(['name', 'description', 'settings']))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');

                return;
            }

            if (! $this->filled('settings.code')) {
                return;
            }

            $exists = Range::withTrashed()
                ->where('settings->code', $this->input('settings.code'))
                ->whereKeyNot($this->route('id'))
                ->exists();

            if ($exists) {
                $validator->errors()->add('settings.code', 'El código ya se encuentra registrado.');
            }

            $repeated = Range::where('settings->max_percent', $this->float('settings.max_percent'))
                ->whereKeyNot($this->route('id'))
                ->exists();

            if ($repeated) {
                $validator->errors()->add('settings.max_percent', 'Otro rango ya tiene ese porcentaje acumulado.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
