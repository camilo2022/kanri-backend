<?php

namespace App\Http\Requests\Typification\PersonType\DocumentType;

use App\Models\DocumentType;

use App\Models\PersonType;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class DocumentTypeAllRequest extends FormRequest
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
        return ['person_types.document_types.all', 'people.store', 'people.update', 'supplier_types.suppliers.store', 'supplier_types.suppliers.update'];
    }

    public function rules(): array
    {
        return [
            'per_page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'page' => ['nullable', 'numeric'],
            'search' => ['nullable', 'string', 'max:100'],
            'column' => ['nullable', 'string', 'in:'.implode(',', array_keys(DocumentType::sortable_columns()))],
            'dir' => ['nullable', 'string', 'in:asc,desc'],
            'with_trashed' => ['required', 'boolean'],
            'person_type_id' => ['required', 'numeric', 'exists:subitems,id,item_id,'.PersonType::ITEM_ID],
        ];
    }

    public function attributes(): array
    {
        return [
            'person_type_id' => 'Tipo de persona',
            'per_page' => 'Registros por pagina.',
            'page' => 'N° de pagina.',
            'search' => 'Filtro de Busqueda.',
            'column' => 'Columna a ordenar.',
            'dir' => 'Sentido del orden.',
            'with_trashed' => 'Registros inactivos',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'person_type_id' => $this->route('person_type_id'),
            'with_trashed' => $this->boolean('with_trashed'),
        ]);
    }
}
