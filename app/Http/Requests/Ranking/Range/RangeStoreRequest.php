<?php

namespace App\Http\Requests\Ranking\Range;

use App\Models\Range;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class RangeStoreRequest extends FormRequest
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
        return ['ranges.store'];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'uppercase', 'string', 'min:1', 'max:50', 'unique:subitems,name,NULL,id,item_id,'.Range::ITEM_ID],
            'description' => ['required', 'uppercase', 'string', 'max:255'],
            'settings' => ['required', 'array'],
            'settings.code' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
            'settings.min_percent' => ['required', 'numeric', 'min:0', 'max:100'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'Nombre',
            'description' => 'Descripción',
            'settings' => 'Configuraciones',
            'settings.code' => 'Código',
            'settings.min_percent' => 'Porcentaje mínimo',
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
            if ($validator->errors()->has('settings.code') || ! $this->filled('settings.code')) {
                return;
            }

            $exists = Range::withTrashed()
                ->where('settings->code', $this->input('settings.code'))
                ->exists();

            if ($exists) {
                $validator->errors()->add('settings.code', 'El código ya se encuentra registrado.');
            }
        });
    }
}
