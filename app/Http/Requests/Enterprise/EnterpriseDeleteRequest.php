<?php

namespace App\Http\Requests\Enterprise;

use App\Models\Headquarter;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class EnterpriseDeleteRequest extends FormRequest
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
        return ['enterprises.delete'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:enterprises,id,deleted_at,NULL'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $validator->errors()->has('id') && Headquarter::where('enterprise_id', $this->route('id'))->exists()) {
                $validator->errors()->add('id', 'La empresa tiene sedes activas: desactívalas primero.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la empresa',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
