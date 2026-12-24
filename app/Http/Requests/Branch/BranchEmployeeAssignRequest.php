<?php

namespace App\Http\Requests\Branch;

use App\Models\Branch;
use App\Models\Employee;
use App\Services\BranchZoningService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class BranchEmployeeAssignRequest extends FormRequest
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
        return ['branches.employee.assign'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:branches,id,deleted_at,NULL'],
            'employee_id' => ['required', 'integer', 'exists:employees,id,deleted_at,NULL'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la sucursal',
            'employee_id' => 'Empleado',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->hasAny(['id', 'employee_id'])) {
                return;
            }

            $branch = Branch::findOrFail($this->route('id'));

            if (! $branch->has_impulse && ! $branch->has_display) {
                $validator->errors()->add('id', 'La sucursal no tiene exhibición ni impulso.');

                return;
            }

            $employee = Employee::findOrFail($this->integer('employee_id'));

            if (! $employee->zones()->exists() || ! app(BranchZoningService::class)->visibleTo(Branch::whereKey($this->route('id')), $employee)->exists()) {
                $validator->errors()->add('employee_id', 'La sucursal no está en las zonas del empleado.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
