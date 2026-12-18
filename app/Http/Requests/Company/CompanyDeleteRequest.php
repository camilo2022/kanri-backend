<?php

namespace App\Http\Requests\Company;

use App\Models\Branch;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class CompanyDeleteRequest extends FormRequest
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
        return ['companies.delete'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:companies,id,deleted_at,NULL'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $validator->errors()->has('id') && Branch::where('company_id', $this->route('id'))->exists()) {
                $validator->errors()->add('id', 'La razón social tiene sucursales activas: desactívalas primero.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la razón social',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
