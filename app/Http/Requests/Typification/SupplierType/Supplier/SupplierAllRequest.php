<?php

namespace App\Http\Requests\Typification\SupplierType\Supplier;

use App\Models\Supplier;

use App\Models\SupplierType;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class SupplierAllRequest extends FormRequest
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
        return ['supplier_types.suppliers.all', 'supply_types.supplies.store', 'supply_types.supplies.update', 'technical_sheets.production_orders.store', 'technical_sheets.production_orders.update', 'management.production.save', 'workflow.processes.settings', 'workflow.processes.subprocesses.settings', 'workflow.processes.subprocesses.operations.settings', 'technical_sheets.store', 'technical_sheets.update', 'technical_sheets.transformations.store', 'technical_sheets.transformations.update', 'supply_types.supplies.all'];
    }

    public function rules(): array
    {
        return [
            'supplier_type_id' => ['required', 'numeric', 'exists:subitems,id,item_id,'.SupplierType::ITEM_ID],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'page' => ['nullable', 'numeric'],
            'search' => ['nullable', 'string', 'max:100'],
            'column' => ['nullable', 'string', 'in:'.implode(',', array_keys(Supplier::sortable_columns()))],
            'dir' => ['nullable', 'string', 'in:asc,desc'],
            'with_trashed' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'supplier_type_id' => 'Tipo de proveedor',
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
            'supplier_type_id' => $this->route('supplier_type_id'),
            'with_trashed' => $this->boolean('with_trashed'),
        ]);
    }
}
