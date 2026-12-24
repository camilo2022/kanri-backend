<?php

namespace App\Http\Requests\Employee;

use App\Models\Employee;
use App\Models\Warehouse;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class EmployeeWarehouseRemoveRequest extends FormRequest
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
        return ['employees.warehouse.remove'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:employees,id,deleted_at,NULL'],
            'warehouse_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.Warehouse::ITEM_ID.',deleted_at,NULL', 'exists:model_has_subitems,subitem_id,model_type,'.Employee::class.',model_id,'.$this->route('id')],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del empleado',
            'warehouse_id' => 'Bodega',
        ];
    }

    public function messages(): array
    {
        return [
            'warehouse_id.exists' => 'El empleado no tiene esa bodega.',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
