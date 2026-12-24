<?php

namespace App\Http\Requests\Company;

use App\Models\Company;
use App\Models\DocumentType;
use App\Services\ContactValidationService;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class CompanyUpdateRequest extends FormRequest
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
        return ['companies.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:companies,id'],
            'customer_id' => ['sometimes', 'required', 'integer', 'exists:customers,id,deleted_at,NULL'],
            'document_type_id' => ['sometimes', 'required', 'numeric', 'exists:subitems,id,item_id,'.DocumentType::ITEM_ID.',deleted_at,NULL'],
            'document' => ['sometimes', 'required', 'string', 'max:30', 'unique:companies,document,'.$this->route('id').',id'],
            'name' => ['sometimes', 'required', 'string', 'uppercase', 'max:150'],
            'email' => ['sometimes', 'nullable', 'string', 'email', 'max:255'],
            'phone_country_id' => ['sometimes', 'required', 'integer', 'exists:countries,id'],
            'phone' => ['sometimes', 'required', 'string', 'max:20'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la razón social',
            'customer_id' => 'Cliente',
            'document_type_id' => 'Tipo de documento',
            'document' => 'Número de documento',
            'name' => 'Razón social',
            'email' => 'Correo',
            'phone_country_id' => 'País del teléfono',
            'phone' => 'Número de teléfono',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $fields = ['customer_id', 'document_type_id', 'document', 'name', 'email', 'phone_country_id', 'phone'];

            if (! $this->hasAny($fields)) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            $record = Company::find($this->route('id'));
            $contact = app(ContactValidationService::class);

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

                if (! $country_id) {
                    $validator->errors()->add('phone_country_id', 'No tiene país del teléfono: envíalo también.');
                } elseif ($error = $contact->phoneError($country_id, $phone)) {
                    $validator->errors()->add('phone', $error);
                }
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (app(PartialUpdateService::class)->unchanged($record, $this->only($fields))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
