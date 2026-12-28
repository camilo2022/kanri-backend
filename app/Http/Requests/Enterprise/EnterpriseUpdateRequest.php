<?php

namespace App\Http\Requests\Enterprise;

use App\Models\Enterprise;
use App\Models\DocumentType;
use App\Models\File;
use App\Models\Headquarter;
use App\Services\ContactValidationService;
use App\Services\LocationService;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class EnterpriseUpdateRequest extends FormRequest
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
        return ['enterprises.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:enterprises,id'],
            'document_type_id' => ['sometimes', 'required', 'numeric', 'exists:subitems,id,item_id,'.DocumentType::ITEM_ID.',deleted_at,NULL'],
            'document' => ['sometimes', 'required', 'string', 'max:30', 'unique:enterprises,document,'.$this->route('id').',id'],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'trade_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'country_id' => ['sometimes', 'required', 'integer', 'exists:countries,id'],
            'legal_representative_id' => ['sometimes', 'required', 'integer', 'exists:people,id,deleted_at,NULL'],
            'email' => ['sometimes', 'nullable', 'string', 'email', 'max:255'],
            'address' => ['sometimes', 'required', 'string', 'max:255'],
            'neighborhood' => ['sometimes', 'required', 'string', 'uppercase', 'max:100'],
            'phone_country_id' => ['sometimes', 'nullable', 'required_with:phone', 'integer', 'exists:countries,id'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'logo' => ['sometimes', 'mimes:jpg,jpeg,png,webp,avif', 'max:10240', 'dimensions:max_width='.File::MAX_IMAGE_SIDE.',max_height='.File::MAX_IMAGE_SIDE],
        ];
    }

    public function messages(): array
    {
        return [
            'logo.max' => 'Se permite máximo :max KB.',
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la empresa',
            'document_type_id' => 'Tipo de documento',
            'document' => 'Número de documento',
            'name' => 'Nombre de la empresa',
            'trade_name' => 'Nombre comercial',
            'country_id' => 'País',
            'legal_representative_id' => 'Representante legal',
            'email' => 'Correo',
            'address' => 'Dirección',
            'neighborhood' => 'Barrio',
            'phone_country_id' => 'País del teléfono',
            'phone' => 'Número de teléfono',
            'logo' => 'Logo',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $fields = ['document_type_id', 'document', 'name', 'trade_name', 'country_id', 'legal_representative_id', 'email', 'address', 'neighborhood', 'phone_country_id', 'phone'];

            if (! $this->hasAny($fields) && ! $this->hasFile('logo')) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            $record = Enterprise::find($this->route('id'));
            $contact = app(ContactValidationService::class);
            $location = app(LocationService::class);

            // Documento según las reglas de su tipo; lo que no llega se toma de lo guardado
            if ($this->hasAny(['document_type_id', 'document']) && ! $validator->errors()->hasAny(['document_type_id', 'document'])) {
                $type_id = $this->has('document_type_id') ? $this->integer('document_type_id') : (int) $record?->document_type_id;
                $document = $this->has('document') ? (string) $this->input('document') : (string) $record?->document;

                if ($error = $contact->documentError($type_id, $document)) {
                    $validator->errors()->add('document', $error);
                }
            }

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

            // Al cambiar el país, ninguna sede activa puede quedar fuera de él
            if ($this->has('country_id') && ! $validator->errors()->has('country_id') && $this->integer('country_id') !== (int) $record?->country_id) {
                $outside = Headquarter::where('enterprise_id', $record?->id)->get()
                    ->filter(fn ($headquarter) => $location->countryId((string) $headquarter->location_type, (int) $headquarter->location_id) !== $this->integer('country_id'));

                if ($outside->isNotEmpty()) {
                    $validator->errors()->add('country_id', 'Hay sedes fuera del nuevo país: '.$outside->pluck('name')->implode(', ').'.');
                }
            }

            if ($validator->errors()->isNotEmpty() || $this->hasFile('logo')) {
                return;
            }

            $sent = $this->only($fields);

            if (app(PartialUpdateService::class)->unchanged($record, $sent)) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }

}
