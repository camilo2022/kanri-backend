<?php

namespace App\Http\Requests\Customer;

use App\Models\Company;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class CustomerDeleteRequest extends FormRequest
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
        return ['customers.delete'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:customers,id,deleted_at,NULL'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $validator->errors()->has('id') && Company::where('customer_id', $this->route('id'))->exists()) {
                $validator->errors()->add('id', 'El cliente tiene razones sociales activas: desactívalas primero.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del cliente',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
