<?php

namespace App\Http\Requests\Employee;

use App\Models\CompensationFund;
use App\Models\Employee;
use App\Models\HealthEntity;
use App\Models\Operation;
use App\Models\PensionFund;
use App\Models\Position;
use App\Models\Process;
use App\Models\RiskManager;
use App\Models\Subitem;
use App\Models\Subprocess;
use App\Services\CatalogService;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class EmployeeUpdateRequest extends FormRequest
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
        return ['employees.update'];
    }

    public function rules(): array
    {
        // La fecha fin se compara con la de inicio que quedaría: la enviada o, si no llega, la guardada
        $start_date = $this->has('start_date') ? $this->input('start_date') : (Employee::find($this->route('id'))?->start_date?->format('Y-m-d') ?? 'start_date');

        return [
            'id' => ['required', 'exists:employees,id'],
            'person_id' => ['sometimes', 'required', 'numeric', 'exists:people,id,deleted_at,NULL', 'unique:employees,person_id,'.$this->route('id').',id'],
            'position_id' => ['sometimes', 'required', 'numeric', 'exists:subitems,id,item_id,'.Position::ITEM_ID],
            'risk_manager_id' => ['sometimes', 'required', 'numeric', 'exists:subitems,id,item_id,'.RiskManager::ITEM_ID],
            'health_entity_id' => ['sometimes', 'required', 'numeric', 'exists:subitems,id,item_id,'.HealthEntity::ITEM_ID],
            'pension_fund_id' => ['sometimes', 'required', 'numeric', 'exists:subitems,id,item_id,'.PensionFund::ITEM_ID],
            'compensation_fund_id' => ['sometimes', 'required', 'numeric', 'exists:subitems,id,item_id,'.CompensationFund::ITEM_ID],
            'start_date' => ['sometimes', 'required', 'date', 'date_format:Y-m-d', 'after_or_equal:1950-01-01', 'before_or_equal:'.now()->addYears(10)->format('Y-m-d')],
            'end_date' => ['sometimes', 'nullable', 'date', 'date_format:Y-m-d', 'after:'.$start_date, 'after_or_equal:1950-01-01', 'before_or_equal:'.now()->addYears(10)->format('Y-m-d')],
            'workstation_id' => ['sometimes', 'nullable', 'integer', 'exists:subitems,id'],
            'latitude' => ['sometimes', 'nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
        ];
    }

    public function messages(): array
    {
        return [
            'end_date.after' => 'La fecha fin debe ser posterior a la fecha de inicio.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (! $this->hasAny(['person_id', 'position_id', 'risk_manager_id', 'health_entity_id', 'pension_fund_id', 'compensation_fund_id', 'start_date', 'end_date', 'workstation_id', 'latitude', 'longitude'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            $employee = Employee::find($this->route('id'));

            app(CatalogService::class)->rejectDeactivated($validator, [
                'position_id' => [Position::class, $employee?->position_id],
                'risk_manager_id' => [RiskManager::class, $employee?->risk_manager_id],
                'health_entity_id' => [HealthEntity::class, $employee?->health_entity_id],
                'pension_fund_id' => [PensionFund::class, $employee?->pension_fund_id],
                'compensation_fund_id' => [CompensationFund::class, $employee?->compensation_fund_id],
                'workstation_id' => [Subitem::class, $employee?->workstation_id],
            ]);

            // Cambiar la persona reasignaría el historial y el contrato del empleado a otra persona: se crea un empleado nuevo
            if ($this->has('person_id') && ! $validator->errors()->has('person_id') && $this->integer('person_id') !== (int) $employee?->person_id) {
                $validator->errors()->add('person_id', 'La persona de un empleado no se puede cambiar.');
            }

            if ($validator->errors()->isEmpty() && app(PartialUpdateService::class)->unchanged($employee, $this->only(['person_id', 'position_id', 'risk_manager_id', 'health_entity_id', 'pension_fund_id', 'compensation_fund_id', 'start_date', 'end_date', 'workstation_id', 'latitude', 'longitude']))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');

                return;
            }

            // Si solo cambia el inicio, el fin guardado tiene que seguir siendo posterior
            if ($this->has('start_date') && ! $this->has('end_date') && ! $validator->errors()->has('start_date') && $employee?->end_date && $employee->end_date->format('Y-m-d') <= $this->input('start_date')) {
                $validator->errors()->add('end_date', 'La fecha fin guardada debe ser posterior a la fecha de inicio: envía también la fecha fin.');
            }

            if ($this->workstation_id && ! Subitem::where('id', $this->workstation_id)
                ->whereIn('item_id', [Process::ITEM_ID, Subprocess::ITEM_ID, Operation::ITEM_ID])
                ->exists()) {
                $validator->errors()->add('workstation_id', 'El puesto debe ser un proceso, subproceso u operación.');
            }

            if ($validator->errors()->isNotEmpty() || ! $this->filled('workstation_id')) {
                return;
            }

            $workstation = Operation::find($this->integer('workstation_id')) ?? Subprocess::find($this->integer('workstation_id')) ?? Process::find($this->integer('workstation_id'));

            $children = match (true) {
                $workstation instanceof Process && $workstation->subprocesses()->exists() => 'subprocesos',
                $workstation instanceof Subprocess && $workstation->operations()->exists() => 'operaciones',
                default => null,
            };

            if ($children) {
                $validator->errors()->add('workstation_id', "{$workstation->name} tiene {$children}; elige uno de ellos.");
            }
        });
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del empleado',
            'person_id' => 'Persona',
            'position_id' => 'Cargo',
            'risk_manager_id' => 'Administradora de Riesgos',
            'health_entity_id' => 'Entidad de Salud',
            'pension_fund_id' => 'Fondo de pensión',
            'compensation_fund_id' => 'Caja de compensación',
            'start_date' => 'Fecha Inicio de Contrato',
            'end_date' => 'Fecha Fin de Contrato',
            'workstation_id' => 'Puesto de trabajo',
            'latitude' => 'Latitud',
            'longitude' => 'Longitud',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
