<?php

namespace App\Http\Requests\Company;

use App\Models\DocumentType;
use App\Services\ContactValidationService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class CompanyStoreRequest extends FormRequest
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
        return ['companies.store'];
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id,deleted_at,NULL'],
            'document_type_id' => ['required', 'numeric', 'exists:subitems,id,item_id,'.DocumentType::ITEM_ID.',deleted_at,NULL'],
            'document' => ['required', 'string', 'max:30', 'unique:companies,document'],
            'name' => ['required', 'string', 'uppercase', 'max:150'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone_country_id' => ['required', 'integer', 'exists:countries,id'],
            'phone' => ['required', 'string', 'max:20'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $contact = app(ContactValidationService::class);

            // Documento según las reglas de su tipo (un tipo sin reglas no se puede usar)
            if (! $validator->errors()->has('document_type_id') && ! $validator->errors()->has('document')) {
                if ($error = $contact->documentError($this->integer('document_type_id'), (string) $this->input('document'))) {
                    $validator->errors()->add('document', $error);
                }
            }

            // Teléfono según las reglas de su país (un país sin reglas no se puede usar)
            if (! $validator->errors()->has('phone_country_id') && ! $validator->errors()->has('phone')) {
                if ($error = $contact->phoneError($this->integer('phone_country_id'), (string) $this->input('phone'))) {
                    $validator->errors()->add('phone', $error);
                }
            }
        });
    }

    public function attributes(): array
    {
        return [
            'customer_id' => 'Cliente',
            'document_type_id' => 'Tipo de documento',
            'document' => 'Número de documento',
            'name' => 'Razón social',
            'email' => 'Correo',
            'phone_country_id' => 'País del teléfono',
            'phone' => 'Número de teléfono',
        ];
    }
}
