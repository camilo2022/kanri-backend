<?php

namespace App\Http\Requests\Customer;

use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class CustomerStoreRequest extends FormRequest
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
        return ['customers.store'];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'uppercase', 'max:255', 'unique:customers,name'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'Nombre',
        ];
    }
}
