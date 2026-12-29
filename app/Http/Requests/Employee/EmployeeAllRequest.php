<?php

namespace App\Http\Requests\Employee;

use App\Models\Employee;

use App\Models\Position;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class EmployeeAllRequest extends FormRequest
{
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Error de validación.',
            'attributes' => $this->attributes(),
            'errors' => $validator->errors()
        ], 422));
    }

    public function authorize(): bool
    {
        return app(PermissionService::class)->authorize($this->user(), $this->permissions());
    }

    public function permissions(): array
    {
        return ['employees.all', 'users.store', 'workflow.processes.settings', 'workflow.processes.subprocesses.settings', 'workflow.processes.subprocesses.operations.settings', 'supply_types.supplies.store', 'supply_types.supplies.update', 'technical_sheets.store', 'technical_sheets.update', 'technical_sheets.transformations.store', 'technical_sheets.transformations.update', 'notification_types.update'];
    }

    public function rules(): array
    {
        $filters = [];

        foreach (array_keys(Employee::filterable_columns()) as $key) {
            $filters['filters.'.$key] = ['nullable', 'array'];
            $filters['filters.'.$key.'.*'] = ['integer'];
        }

        return $filters + [
            'filters' => ['nullable', 'array:'.implode(',', array_keys(Employee::filterable_columns()))],
            'position_id' => ['nullable', 'numeric', 'exists:subitems,id,item_id,'.Position::ITEM_ID],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'page' => ['nullable', 'numeric'],
            'search' => ['nullable', 'string', 'max:100'],
            'column' => ['nullable', 'string', 'in:'.implode(',', array_keys(Employee::sortable_columns()))],
            'dir' => ['nullable', 'string', 'in:asc,desc'],
            'with_trashed' => ['required', 'boolean'],
            'with_user' => ['nullable', 'boolean']
        ];
    }

    public function attributes(): array
    {
        return [
            'filters' => 'Filtros',
            'filters.area' => 'Área',
            'filters.area.*' => 'Área',
            'filters.position' => 'Cargo',
            'filters.position.*' => 'Cargo',
            'filters.workstation' => 'Puesto de trabajo',
            'filters.workstation.*' => 'Puesto de trabajo',
            'filters.risk_manager' => 'ARL',
            'filters.risk_manager.*' => 'ARL',
            'filters.health_entity' => 'EPS',
            'filters.health_entity.*' => 'EPS',
            'filters.pension_fund' => 'Fondo de pensión',
            'filters.pension_fund.*' => 'Fondo de pensión',
            'filters.compensation_fund' => 'Caja de compensación',
            'filters.compensation_fund.*' => 'Caja de compensación',
            'position_id' => 'Cargo',
            'per_page' => 'Registros por pagina.',
            'page' => 'N° de pagina.',
            'search' => 'Filtro de Busqueda.',
            'column' => 'Columna a ordenar.',
            'dir' => 'Sentido del orden.',
            'with_trashed' => 'Registros inactivos',
            'with_user' => 'Usuario asociado'

        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['with_trashed' => $this->boolean('with_trashed')]);
        if ($this->has('with_user')) {
            $this->merge(['with_user' => $this->boolean('with_user')]);
        }
    }
}
