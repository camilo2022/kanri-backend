<?php

namespace App\Http\Requests\Typification\SupplyType\Supply;

use App\Models\Supply;
use App\Models\SupplyType;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class SupplyAllRequest extends FormRequest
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
        return ['supply_types.supplies.all', 'workflow.processes.settings', 'workflow.processes.subprocesses.settings', 'workflow.processes.subprocesses.operations.settings', 'technical_sheets.production_orders.store', 'technical_sheets.production_orders.update', 'management.production.save', 'supply_types.supplies.store', 'supply_types.supplies.update', 'technical_sheets.store', 'technical_sheets.update', 'technical_sheets.transformations.store', 'technical_sheets.transformations.update'];
    }

    public function rules(): array
    {
        $filters = [];

        foreach (array_keys(Supply::filterable_columns()) as $key) {
            $filters['filters.'.$key] = ['nullable', 'array'];
            $filters['filters.'.$key.'.*'] = ['integer'];
        }

        return $filters + [
            'filters' => ['nullable', 'array:'.implode(',', array_keys(Supply::filterable_columns()))],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'page' => ['nullable', 'numeric'],
            'search' => ['nullable', 'string', 'max:100'],
            'column' => ['nullable', 'string', 'in:'.implode(',', array_keys(Supply::sortable_columns()))],
            'dir' => ['nullable', 'string', 'in:asc,desc'],
            'with_trashed' => ['required', 'boolean'],
            'supply_type_id' => ['nullable', 'numeric', 'exists:subitems,id,item_id,'.SupplyType::ITEM_ID],
            'supply_id' => ['nullable', 'integer', 'exists:subitems,id,item_id,'.Supply::ITEM_ID],
        ];
    }

    public function attributes(): array
    {
        $filters = ['filters' => 'Filtros'];

        foreach (Supply::form_fields()->where('type', 'selectdinamic') as $field) {
            $filters['filters.'.$field->field] = $field->label ?? $field->field;
            $filters['filters.'.$field->field.'.*'] = $field->label ?? $field->field;
        }

        return $filters + [
            'per_page' => 'Registros por pagina.',
            'page' => 'N° de pagina.',
            'search' => 'Filtro de Busqueda.',
            'column' => 'Columna a ordenar.',
            'dir' => 'Sentido del orden.',
            'with_trashed' => 'Registros inactivos',
            'supply_id' => 'Insumo relacionado',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['with_trashed' => $this->boolean('with_trashed')]);
    }
}
