<?php

namespace App\Http\Requests\Employee;

use App\Models\Employee;
use App\Models\Warehouse;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class EmployeeWarehouseAssignRequest extends FormRequest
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
        return ['employees.warehouse.assign'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:employees,id,deleted_at,NULL'],
            'warehouse_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.Warehouse::ITEM_ID.',deleted_at,NULL'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del empleado',
            'warehouse_id' => 'Bodega',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->hasAny(['id', 'warehouse_id'])) {
                return;
            }

            // La bodega es de una de las sedes del empleado
            $headquarters = Employee::find($this->route('id'))->headquarters()->pluck('headquarters.id');

            if (! Warehouse::find($this->integer('warehouse_id'))->headquarters()->whereIn('headquarters.id', $headquarters)->exists()) {
                $validator->errors()->add('warehouse_id', 'La bodega no es de ninguna de las sedes del empleado.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
