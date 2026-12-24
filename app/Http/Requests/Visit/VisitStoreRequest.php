<?php

namespace App\Http\Requests\Visit;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Employee;
use App\Services\BranchZoningService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class VisitStoreRequest extends FormRequest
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
        return ['visits.store', 'visits.store.seller'];
    }

    public function rules(): array
    {
        $table = match ($this->input('visited_type')) {
            Customer::class => 'customers',
            Company::class => 'companies',
            Branch::class => 'branches',
            default => null,
        };

        return [
            'employee_id' => ['nullable', 'numeric', 'exists:employees,id,deleted_at,NULL'],
            'visited_type' => ['required', 'string', 'in:'.implode(',', [Customer::class, Company::class, Branch::class])],
            'visited_id' => ['required', 'integer', ...($table ? ['exists:'.$table.',id,deleted_at,NULL'] : [])],
            'scheduled_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ];
    }

    public function attributes(): array
    {
        return [
            'employee_id' => 'Empleado',
            'visited_type' => 'Tipo de lo visitado',
            'visited_id' => 'Lo visitado',
            'scheduled_date' => 'Fecha programada',
        ];
    }

    public function messages(): array
    {
        return [
            'visited_id.exists' => 'Lo visitado no existe.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $employee = Employee::find($this->integer('employee_id') ?: $this->user()->employee_id);

            if (! $employee) {
                $validator->errors()->add('employee_id', 'Indica el empleado que hace la visita.');

                return;
            }

            // Sin el permiso para programar a cualquiera, solo programa su propia ruta
            if (! $this->user()->getDirectPermissions()->contains('name', 'visits.store') && $employee->id !== $this->user()->employee_id) {
                $validator->errors()->add('employee_id', 'Solo puedes programar visitas de tu propia ruta.');

                return;
            }

            // Una sucursal se visita si está en las zonas del empleado
            if ($this->input('visited_type') === Branch::class && ! app(BranchZoningService::class)->visibleTo(Branch::whereKey($this->integer('visited_id')), $employee)->exists()) {
                $validator->errors()->add('visited_id', 'La sucursal no está en las zonas del empleado.');
            }
        });
    }

    protected function passedValidation()
    {
        $this->merge(['employee_id' => $this->integer('employee_id') ?: $this->user()->employee_id]);
    }
}
