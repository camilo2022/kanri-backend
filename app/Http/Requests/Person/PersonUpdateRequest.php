<?php

namespace App\Http\Requests\Person;

use App\Models\BloodType;
use App\Models\DocumentType;
use App\Models\File;
use App\Models\Gender;
use App\Models\Person;
use App\Services\CatalogService;
use App\Services\ContactValidationService;
use App\Services\LegalPersonService;
use App\Services\LocationService;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PersonUpdateRequest extends FormRequest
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
        return ['people.update'];
    }

    private function isLegal(): bool
    {
        $document_type_id = $this->has('document_type_id') ? $this->integer('document_type_id') : (int) Person::find($this->route('id'))?->document_type_id;

        return app(LegalPersonService::class)->isLegal($document_type_id);
    }

    public function rules(): array
    {
        $legal = $this->isLegal();

        return [
            'id' => ['required', 'exists:people,id'],
            'document_type_id' => ['sometimes', 'required', 'numeric', 'exists:subitems,id,item_id,'.DocumentType::ITEM_ID],
            'document' => ['sometimes', 'required', 'string', 'max:30', 'unique:people,document,'.$this->route('id').',id'],
            'names' => $legal
                ? ['sometimes', 'required', 'string', 'max:'.LegalPersonService::NAME_MAX, 'regex:'.LegalPersonService::NAME_REGEX]
                : ['sometimes', 'required', 'string', 'max:60', 'regex:/^[A-Za-zÁÉÍÓÚáéíóúÑñ\s]+$/'],
            'last_names' => $legal ? ['sometimes', 'nullable'] : ['sometimes', 'required', 'string', 'max:60', 'regex:/^[A-Za-zÁÉÍÓÚáéíóúÑñ\s]+$/'],
            'gender_id' => $legal ? ['sometimes', 'nullable'] : ['sometimes', 'required', 'numeric', 'exists:subitems,id,item_id,'.Gender::ITEM_ID],
            'birth_date' => $legal ? ['sometimes', 'nullable'] : ['sometimes', 'required', 'date', 'date_format:Y-m-d', 'after_or_equal:-90 years', 'before_or_equal:-18 years'],
            'blood_type_id' => $legal ? ['sometimes', 'nullable'] : ['sometimes', 'required', 'numeric', 'exists:subitems,id,item_id,'.BloodType::ITEM_ID],
            'email' => ['sometimes', 'nullable', 'string', 'email', 'max:255', 'unique:people,email,'.$this->route('id').',id'],
            // El tipo y el id de la ubicación viajan juntos: si llega uno, llega el otro
            'location_type' => ['filled', 'required_with:location_id', 'string', 'in:'.implode(',', array_keys(LocationService::LOCATION_TYPES))],
            'location_id' => ['filled', 'required_with:location_type', 'integer'],
            'address' => ['sometimes', 'required', 'string', 'max:255'],
            'neighborhood' => ['sometimes', 'nullable', 'string', 'uppercase', 'max:100'],
            'phone_country_id' => ['sometimes', 'required', 'integer', 'exists:countries,id'],
            'phone' => ['sometimes', 'required', 'string', 'max:20'],
            'photo' => ['sometimes', 'mimes:jpg,jpeg,png,webp,avif', 'max:10240', 'dimensions:max_width='.File::MAX_IMAGE_SIDE.',max_height='.File::MAX_IMAGE_SIDE],
        ];
    }
    public function messages(): array
    {
        return [
            'last_names.regex' => 'Usa solo letras y espacios; no se permiten números ni símbolos.',
            'names.regex' => $this->isLegal() ? 'Usa solo letras, números, espacios y . , & - ( ) /.' : 'Usa solo letras y espacios; no se permiten números ni símbolos.',
            'photo.max' => 'Se permite máximo :max KB.',
            'phone_country_id.required' => ContactValidationService::PHONE_COUNTRY_REQUIRED,
            'phone.required' => ContactValidationService::PHONE_REQUIRED,
            'birth_date.before_or_equal' => 'La persona debe ser mayor de edad.',
            'birth_date.after_or_equal' => 'La fecha de nacimiento no puede ser de hace más de 90 años.',
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la persona',
            'document' => 'Número de documento',
            'names' => $this->isLegal() ? 'Razón social' : 'Nombres',
            'last_names' => 'Apellidos',
            'gender_id' => 'Genero',
            'birth_date' => 'Fecha de nacimiento',
            'blood_type_id' => 'Tipo de sangre',
            'address' => 'Dirección',
            'email' => 'Correo',
            'location_type' => 'Nivel de la ubicación',
            'location_id' => 'Ubicación',
            'neighborhood' => 'Barrio',
            'phone_country_id' => 'País del teléfono',
            'phone' => 'Número de teléfono',
            'photo' => 'Foto',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $fields = ['document_type_id', 'document', 'names', 'last_names', 'gender_id', 'birth_date', 'blood_type_id', 'email', 'location_type', 'location_id', 'address', 'neighborhood', 'phone_country_id', 'phone'];

            if (! $this->hasAny($fields) && ! $this->hasFile('photo')) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            $person = Person::find($this->route('id'));
            $contact = app(ContactValidationService::class);
            $location = app(LocationService::class);

            app(CatalogService::class)->rejectDeactivated($validator, [
                'document_type_id' => [DocumentType::class, $person?->document_type_id],
                'gender_id' => [Gender::class, $person?->gender_id],
                'blood_type_id' => [BloodType::class, $person?->blood_type_id],
            ]);

            $contact->mergePhoneRequired($validator->errors(), 'phone_country_id', 'phone');

            // Documento según las reglas de su tipo; lo que no llega se toma de lo guardado
            if ($this->hasAny(['document_type_id', 'document']) && ! $validator->errors()->hasAny(['document_type_id', 'document'])) {
                $type_id = $this->has('document_type_id') ? $this->integer('document_type_id') : (int) $person?->document_type_id;
                $document = $this->has('document') ? (string) $this->input('document') : (string) $person?->document;

                if ($error = $contact->documentError($type_id, $document)) {
                    $validator->errors()->add('document', $error);
                }
            }

            // Teléfono según las reglas de su país: si cambia el país hay que enviar también el teléfono
            if ($this->has('phone_country_id') && ! $this->has('phone') && ! $validator->errors()->has('phone_country_id') && $this->integer('phone_country_id') !== (int) $person?->phone_country_id) {
                $validator->errors()->add('phone', 'Al cambiar el país debes enviar también el teléfono.');
            } elseif ($this->hasAny(['phone_country_id', 'phone']) && ! $validator->errors()->hasAny(['phone_country_id', 'phone'])) {
                $country_id = $this->has('phone_country_id') ? $this->integer('phone_country_id') : (int) $person?->phone_country_id;
                $phone = $this->has('phone') ? (string) $this->input('phone') : (string) $person?->phone;

                if (! $country_id) {
                    $validator->errors()->add('phone_country_id', 'La persona no tiene país del teléfono: envíalo también.');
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

            if ($validator->errors()->isNotEmpty() || $this->hasFile('photo')) {
                return;
            }

            $sent = $this->only($fields);

            if (isset($sent['location_type'])) {
                $sent['location_type'] = LocationService::LOCATION_TYPES[$sent['location_type']] ?? $sent['location_type'];
            }

            if (app(PartialUpdateService::class)->unchanged($person, $sent)) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }
    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')] + app(LegalPersonService::class)->uppercased($this->only(['names', 'last_names'])));
    }

    protected function passedValidation()
    {
        if ($this->has('location_type')) {
            $this->merge(['location_type' => LocationService::LOCATION_TYPES[$this->input('location_type')]]);
        }
    }
}