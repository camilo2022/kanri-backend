<?php

namespace App\Http\Requests\Customer;

use App\Models\Customer;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class CustomerUpdateRequest extends FormRequest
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
        return ['customers.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:customers,id'],
            'name' => ['sometimes', 'required', 'string', 'uppercase', 'max:255', 'unique:customers,name,'.$this->route('id').',id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del cliente',
            'name' => 'Nombre',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $this->hasAny(['name'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (app(PartialUpdateService::class)->unchanged(Customer::find($this->route('id')), $this->only(['name']))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
