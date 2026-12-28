<?php

namespace App\Http\Requests\Branch;

use App\Models\Branch;
use App\Models\Subzone;
use App\Models\Zone;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class BranchAllRequest extends FormRequest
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
        return ['branches.all', 'reports.view.visits'];
    }

    public function rules(): array
    {
        return [
            'company_id' => ['nullable', 'numeric', 'exists:companies,id'],
            'zone_id' => ['nullable', 'integer', 'exists:subitems,id,item_id,'.Zone::ITEM_ID.',deleted_at,NULL'],
            'subzone_id' => ['nullable', 'integer', 'exists:subitems,id,item_id,'.Subzone::ITEM_ID.',deleted_at,NULL'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'page' => ['nullable', 'numeric'],
            'search' => ['nullable', 'string', 'max:100'],
            'column' => ['nullable', 'string', 'in:'.implode(',', array_keys(Branch::sortable_columns()))],
            'dir' => ['nullable', 'string', 'in:asc,desc'],
            'with_trashed' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'company_id' => 'Razón social',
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

        if ($this->route('company_id')) {
            $this->merge(['company_id' => $this->route('company_id')]);
        }
    }
}
