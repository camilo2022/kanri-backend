<?php

namespace App\Http\Requests\Enterprise;

use App\Models\DocumentType;
use App\Models\File;
use App\Services\ContactValidationService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class EnterpriseStoreRequest extends FormRequest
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
        return ['enterprises.store'];
    }

    public function rules(): array
    {
        return [
            'document_type_id' => ['required', 'numeric', 'exists:subitems,id,item_id,'.DocumentType::ITEM_ID.',deleted_at,NULL'],
            'document' => ['required', 'string', 'max:30', 'unique:enterprises,document'],
            'name' => ['required', 'string', 'max:150'],
            'trade_name' => ['nullable', 'string', 'max:150'],
            'country_id' => ['required', 'integer', 'exists:countries,id'],
            'legal_representative_id' => ['required', 'integer', 'exists:people,id,deleted_at,NULL'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            'neighborhood' => ['required', 'string', 'uppercase', 'max:100'],
            'phone_country_id' => ['nullable', 'required_with:phone', 'integer', 'exists:countries,id'],
            'phone' => ['nullable', 'string', 'max:20'],
            'logo' => ['sometimes', 'mimes:jpg,jpeg,png,webp,avif', 'max:10240', 'dimensions:max_width='.File::MAX_IMAGE_SIDE.',max_height='.File::MAX_IMAGE_SIDE],
        ];
    }

    public function messages(): array
    {
        return [
            'logo.max' => 'Se permite máximo :max KB.',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $service = app(ContactValidationService::class);

            // Documento según las reglas de su tipo (un tipo sin reglas no se puede usar)
            if (! $validator->errors()->has('document_type_id') && ! $validator->errors()->has('document')) {
                if ($error = $service->documentError($this->integer('document_type_id'), (string) $this->input('document'))) {
                    $validator->errors()->add('document', $error);
                }
            }

            // Teléfono según las reglas de su país (un país sin reglas no se puede usar)
            if ($this->filled('phone') && ! $validator->errors()->has('phone_country_id') && ! $validator->errors()->has('phone')) {
                if ($error = $service->phoneError($this->integer('phone_country_id'), (string) $this->input('phone'))) {
                    $validator->errors()->add('phone', $error);
                }
            }
        });
    }

    public function attributes(): array
    {
        return [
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
}
