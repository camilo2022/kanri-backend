<?php

namespace App\Http\Requests\Company;

use App\Models\Company;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class CompanyRestoreRequest extends FormRequest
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
        return ['companies.restore'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', Rule::exists('companies', 'id')->whereNotNull('deleted_at')],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $validator->errors()->has('id') && Company::withTrashed()->with('customer')->find($this->route('id'))?->customer?->trashed()) {
                $validator->errors()->add('id', 'El cliente de la razón social está desactivado: restáuralo primero.');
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
