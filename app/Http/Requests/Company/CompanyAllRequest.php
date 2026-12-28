<?php

namespace App\Http\Requests\Company;

use App\Models\Company;
use App\Models\Subzone;
use App\Models\Zone;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class CompanyAllRequest extends FormRequest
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
        return ['companies.all', 'reports.view.visits'];
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['nullable', 'numeric', 'exists:customers,id'],
            'zone_id' => ['nullable', 'integer', 'exists:subitems,id,item_id,'.Zone::ITEM_ID.',deleted_at,NULL'],
            'subzone_id' => ['nullable', 'integer', 'exists:subitems,id,item_id,'.Subzone::ITEM_ID.',deleted_at,NULL'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'page' => ['nullable', 'numeric'],
            'search' => ['nullable', 'string', 'max:100'],
            'column' => ['nullable', 'string', 'in:'.implode(',', array_keys(Company::sortable_columns()))],
            'dir' => ['nullable', 'string', 'in:asc,desc'],
            'with_trashed' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'customer_id' => 'Cliente',
            'zone_id' => 'Zona',
            'subzone_id' => 'Subzona',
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
        $this->merge(['with_trashed' => $this->boolean('with_trashed')]);

        if ($this->route('customer_id')) {
            $this->merge(['customer_id' => $this->route('customer_id')]);
        }
    }
}
