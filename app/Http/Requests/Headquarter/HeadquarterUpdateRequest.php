<?php

namespace App\Http\Requests\Headquarter;

use App\Models\Enterprise;
use App\Models\Headquarter;
use App\Services\ContactValidationService;
use App\Services\LocationService;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class HeadquarterUpdateRequest extends FormRequest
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
        return ['headquarters.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:headquarters,id'],
            'enterprise_id' => ['sometimes', 'required', 'integer', 'exists:enterprises,id,deleted_at,NULL'],
            'code' => ['sometimes', 'required', 'string', 'max:5', 'uppercase', Rule::unique('headquarters', 'code')->where('enterprise_id', $this->input('enterprise_id', Headquarter::find($this->route('id'))?->enterprise_id))->ignore($this->route('id'))],
            'name' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('headquarters', 'name')->where('enterprise_id', $this->input('enterprise_id', Headquarter::find($this->route('id'))?->enterprise_id))->ignore($this->route('id'))],
            'location_type' => ['filled', 'required_with:location_id', 'string', 'in:'.implode(',', array_keys(LocationService::LOCATION_TYPES))],
            'location_id' => ['filled', 'required_with:location_type', 'integer'],
            'address' => ['sometimes', 'required', 'string', 'max:255'],
            'neighborhood' => ['sometimes', 'required', 'string', 'uppercase', 'max:100'],
            'phone_country_id' => ['sometimes', 'nullable', 'required_with:phone', 'integer', 'exists:countries,id'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'settings' => ['sometimes', 'nullable', 'array'],
            'settings.syncs' => ['nullable', 'array'],
            'settings.syncs.*.system' => ['required', 'string', 'in:siesa,tns', 'distinct'],
            'settings.syncs.*.code' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la sede',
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

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $fields = ['enterprise_id', 'code', 'name', 'location_type', 'location_id', 'address', 'neighborhood', 'phone_country_id', 'phone', 'settings'];

            if (! $this->hasAny($fields)) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            $record = Headquarter::find($this->route('id'));
            $contact = app(ContactValidationService::class);
            $location = app(LocationService::class);

            // Teléfono según las reglas de su país: si cambia el país hay que enviar también el teléfono
            if ($this->has('phone_country_id') && ! $this->has('phone') && ! $validator->errors()->has('phone_country_id') && $this->integer('phone_country_id') !== (int) $record?->phone_country_id) {
                $validator->errors()->add('phone', 'Al cambiar el país debes enviar también el teléfono.');
            } elseif ($this->hasAny(['phone_country_id', 'phone']) && ! $validator->errors()->hasAny(['phone_country_id', 'phone'])) {
                $country_id = $this->has('phone_country_id') ? $this->integer('phone_country_id') : (int) $record?->phone_country_id;
                $phone = $this->has('phone') ? (string) $this->input('phone') : (string) $record?->phone;

                if ($phone === '') {
                    // Sin teléfono: no hay nada que validar
                } elseif (! $country_id) {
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

            // La sede debe estar en el país de su empresa; lo que no llega se toma de lo guardado
            if ($this->hasAny(['enterprise_id', 'location_type', 'location_id']) && ! $validator->errors()->hasAny(['enterprise_id', 'location_type', 'location_id'])) {
                $enterprise = Enterprise::find($this->has('enterprise_id') ? $this->integer('enterprise_id') : $record?->enterprise_id);
                $type = $this->has('location_type') ? (string) $this->input('location_type') : (string) $record?->location_type;
                $id = $this->has('location_id') ? $this->integer('location_id') : (int) $record?->location_id;

                if ($location->countryId($type, $id) !== (int) $enterprise?->country_id) {
                    $validator->errors()->add('location_id', 'La ubicación debe estar en el país de la empresa.');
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
