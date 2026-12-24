<?php

namespace App\Http\Requests\Budget;

use App\Models\Collection;
use App\Models\Employee;
use App\Models\Trademark;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class BudgetStoreRequest extends FormRequest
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
        return ['budgets.store'];
    }

    public function rules(): array
    {
        return [
            'collection_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.Collection::ITEM_ID.',deleted_at,NULL'],
            'branch_id' => ['required', 'integer', 'exists:branches,id,deleted_at,NULL'],
            'employee_id' => ['required', 'integer', 'exists:employees,id,deleted_at,NULL'],
            'trademark_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.Trademark::ITEM_ID.',deleted_at,NULL', 'exists:model_has_subitems,subitem_id,model_type,'.Employee::class.',model_id,'.$this->integer('employee_id'), 'unique:budgets,trademark_id,NULL,id,collection_id,'.$this->integer('collection_id').',branch_id,'.$this->integer('branch_id').',employee_id,'.$this->integer('employee_id')],
            'quantity' => ['required', 'integer', 'min:1', 'max:9999999'],
        ];
    }

    public function attributes(): array
    {
        return [
            'collection_id' => 'Correría',
            'branch_id' => 'Sucursal',
            'employee_id' => 'Vendedor',
            'trademark_id' => 'Marca',
            'quantity' => 'Cantidad',
        ];
    }

    public function messages(): array
    {
        return [
            'trademark_id.exists' => 'La marca no existe o el vendedor no la tiene asignada.',
            'trademark_id.unique' => 'Ya hay un presupuesto de esa sucursal, vendedor, marca y correría, activo o desactivado.',
        ];
    }
}
