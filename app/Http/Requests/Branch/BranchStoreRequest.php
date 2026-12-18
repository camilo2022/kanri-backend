<?php

namespace App\Http\Requests\Branch;

use App\Services\ContactValidationService;
use App\Services\LocationService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class BranchStoreRequest extends FormRequest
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
        return ['branches.store'];
    }

    public function rules(): array
    {
        return [
            'company_id' => ['required', 'integer', 'exists:companies,id,deleted_at,NULL'],
            'code' => ['required', 'string', 'regex:/^(00[1-9]|0[1-9][0-9]|100)$/', Rule::unique('branches', 'code')->where('company_id', $this->input('company_id'))],
            'name' => ['required', 'string', 'max:150'],
            'location_type' => ['required', 'string', 'in:'.implode(',', array_keys(LocationService::LOCATION_TYPES))],
            'location_id' => ['required', 'integer'],
            'address' => ['required', 'string', 'max:255'],
            'neighborhood' => ['nullable', 'string', 'uppercase', 'max:100'],
            'phone_country_id' => ['required', 'integer', 'exists:countries,id'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.regex' => 'El número de la sucursal debe tener 3 dígitos, de 001 a 100.',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $contact = app(ContactValidationService::class);
            $location = app(LocationService::class);

            // Teléfono según las reglas de su país (un país sin reglas no se puede usar)
            if (! $validator->errors()->has('phone_country_id') && ! $validator->errors()->has('phone')) {
                if ($error = $contact->phoneError($this->integer('phone_country_id'), (string) $this->input('phone'))) {
                    $validator->errors()->add('phone', $error);
                }
            }

            // Ubicación en el último nivel disponible (país, departamento o ciudad)
            if (! $validator->errors()->has('location_type') && ! $validator->errors()->has('location_id')) {
                if ($error = $location->locationError((string) $this->input('location_type'), $this->integer('location_id'))) {
                    $validator->errors()->add('location_id', $error);
                }
            }
        });
    }

    public function attributes(): array
    {
        return [
            'company_id' => 'Razón social',
            'code' => 'Número de la sucursal',
            'name' => 'Nombre de la sucursal',
            'location_type' => 'Nivel de la ubicación',
            'location_id' => 'Ubicación',
            'address' => 'Dirección',
            'neighborhood' => 'Barrio',
            'phone_country_id' => 'País del teléfono',
            'phone' => 'Número de teléfono',
            'email' => 'Correo',
        ];
    }

    protected function passedValidation()
    {
        $this->merge(['location_type' => LocationService::LOCATION_TYPES[$this->input('location_type')]]);
    }
}
