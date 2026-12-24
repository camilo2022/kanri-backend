<?php

namespace App\Http\Requests\Branch;

use App\Models\Branch;
use App\Services\ContactValidationService;
use App\Services\LocationService;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class BranchUpdateRequest extends FormRequest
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
        return ['branches.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:branches,id'],
            'company_id' => ['sometimes', 'required', 'integer', 'exists:companies,id,deleted_at,NULL'],
            'code' => ['sometimes', 'required', 'string', 'regex:/^(00[1-9]|0[1-9][0-9]|100)$/', Rule::unique('branches', 'code')->where('company_id', $this->input('company_id', Branch::find($this->route('id'))?->company_id))->ignore($this->route('id'))],
            'name' => ['sometimes', 'required', 'string', 'uppercase', 'max:150'],
            // El tipo y el id de la ubicación viajan juntos: si llega uno, llega el otro
            'location_type' => ['filled', 'required_with:location_id', 'string', 'in:'.implode(',', array_keys(LocationService::LOCATION_TYPES))],
            'location_id' => ['filled', 'required_with:location_type', 'integer'],
            'address' => ['sometimes', 'required', 'string', 'uppercase', 'max:255'],
            'latitude' => ['sometimes', 'nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'has_impulse' => ['sometimes', 'required', 'boolean'],
            'has_display' => ['sometimes', 'required', 'boolean'],
            'neighborhood' => ['sometimes', 'nullable', 'string', 'uppercase', 'max:100'],
            'phone_country_id' => ['sometimes', 'required', 'integer', 'exists:countries,id'],
            'phone' => ['sometimes', 'required', 'string', 'max:20'],
            'email' => ['sometimes', 'nullable', 'string', 'email', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la sucursal',
            'company_id' => 'Razón social',
            'code' => 'Número de la sucursal',
            'name' => 'Nombre de la sucursal',
            'location_type' => 'Nivel de la ubicación',
            'location_id' => 'Ubicación',
            'address' => 'Dirección',
            'latitude' => 'Latitud',
            'longitude' => 'Longitud',
            'has_impulse' => 'Tiene impulso',
            'has_display' => 'Tiene exhibidores',
            'neighborhood' => 'Barrio',
            'phone_country_id' => 'País del teléfono',
            'phone' => 'Número de teléfono',
            'email' => 'Correo',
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
            $fields = ['company_id', 'code', 'name', 'location_type', 'location_id', 'address', 'latitude', 'longitude', 'has_impulse', 'has_display', 'neighborhood', 'phone_country_id', 'phone', 'email'];

            if (! $this->hasAny($fields)) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            $record = Branch::find($this->route('id'));
            $contact = app(ContactValidationService::class);
            $location = app(LocationService::class);

            // Teléfono según las reglas de su país: si cambia el país hay que enviar también el teléfono
            if ($this->has('phone_country_id') && ! $this->has('phone') && ! $validator->errors()->has('phone_country_id') && $this->integer('phone_country_id') !== (int) $record?->phone_country_id) {
                $validator->errors()->add('phone', 'Al cambiar el país debes enviar también el teléfono.');
            } elseif ($this->hasAny(['phone_country_id', 'phone']) && ! $validator->errors()->hasAny(['phone_country_id', 'phone'])) {
                $country_id = $this->has('phone_country_id') ? $this->integer('phone_country_id') : (int) $record?->phone_country_id;
                $phone = $this->has('phone') ? (string) $this->input('phone') : (string) $record?->phone;

                if (! $country_id) {
                    $validator->errors()->add('phone_country_id', 'No tiene país del teléfono: envíalo también.');
                } elseif ($error = $contact->phoneError($country_id, $phone)) {
                    $validator->errors()->add('phone', $error);
                }
            }

            // Ubicación en el último nivel disponible (país, departamento o ciudad)
            if ($this->hasAny(['location_type', 'location_id']) && ! $validator->errors()->hasAny(['location_type', 'location_id'])) {
                if ($error = $location->locationError((string) $this->input('location_type'), $this->integer('location_id'))) {
                    $validator->errors()->add('location_id', $error);
                }
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $sent = $this->only($fields);

            if (isset($sent['location_type'])) {
                $sent['location_type'] = LocationService::LOCATION_TYPES[$sent['location_type']] ?? $sent['location_type'];
            }

            if (app(PartialUpdateService::class)->unchanged($record, $sent)) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }

    protected function passedValidation()
    {
        if ($this->has('location_type')) {
            $this->merge(['location_type' => LocationService::LOCATION_TYPES[$this->input('location_type')]]);
        }
    }
}
