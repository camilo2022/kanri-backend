<?php

namespace App\Http\Requests\Headquarter;

use App\Models\Enterprise;
use App\Services\ContactValidationService;
use App\Services\LocationService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class HeadquarterStoreRequest extends FormRequest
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
        return ['headquarters.store'];
    }

    public function rules(): array
    {
        return [
            'enterprise_id' => ['required', 'integer', 'exists:enterprises,id,deleted_at,NULL'],
            'code' => ['required', 'string', 'max:5', 'uppercase', Rule::unique('headquarters', 'code')->where('enterprise_id', $this->input('enterprise_id'))],
            'name' => ['required', 'string', 'max:100', Rule::unique('headquarters', 'name')->where('enterprise_id', $this->input('enterprise_id'))],
            'location_type' => ['required', 'string', 'in:'.implode(',', array_keys(LocationService::LOCATION_TYPES))],
            'location_id' => ['required', 'integer'],
            'address' => ['required', 'string', 'max:255'],
            'neighborhood' => ['required', 'string', 'uppercase', 'max:100'],
            'phone_country_id' => ['nullable', 'required_with:phone', 'integer', 'exists:countries,id'],
            'phone' => ['nullable', 'string', 'max:20'],
            'settings' => ['nullable', 'array'],
            'settings.syncs' => ['nullable', 'array'],
            'settings.syncs.*.system' => ['required', 'string', 'in:siesa,tns', 'distinct'],
            'settings.syncs.*.code' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $contact = app(ContactValidationService::class);
            $location = app(LocationService::class);

            // Teléfono según las reglas de su país (un país sin reglas no se puede usar)
            if ($this->filled('phone') && ! $validator->errors()->has('phone_country_id') && ! $validator->errors()->has('phone')) {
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

            // La sede debe estar en el país de su empresa
            if (! $validator->errors()->hasAny(['enterprise_id', 'location_type', 'location_id'])) {
                $enterprise = Enterprise::find($this->integer('enterprise_id'));

                if ($location->countryId((string) $this->input('location_type'), $this->integer('location_id')) !== (int) $enterprise?->country_id) {
                    $validator->errors()->add('location_id', 'La ubicación debe estar en el país de la empresa.');
                }
            }
        });
    }

    public function attributes(): array
    {
        return [
            'enterprise_id' => 'Empresa',
            'code' => 'Código',
            'name' => 'Nombre',
            'location_type' => 'Nivel de la ubicación',
            'location_id' => 'Ubicación',
            'address' => 'Dirección',
            'neighborhood' => 'Barrio',
            'phone_country_id' => 'País del teléfono',
            'phone' => 'Número de teléfono',
            'settings' => 'Configuraciones',
            'settings.syncs' => 'Sistemas',
            'settings.syncs.*.system' => 'Sistema',
            'settings.syncs.*.code' => 'Código en el sistema',
        ];
    }

    public function messages(): array
    {
        return [
            'settings.syncs.*.code.regex' => 'El código del sistema solo puede tener letras mayúsculas y números.',
            'settings.syncs.*.system.distinct' => 'No puedes repetir el sistema.',
        ];
    }

    protected function passedValidation()
    {
        $this->merge(['location_type' => LocationService::LOCATION_TYPES[$this->input('location_type')]]);
    }
}
