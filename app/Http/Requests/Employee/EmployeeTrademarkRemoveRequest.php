<?php

namespace App\Http\Requests\Employee;

use App\Models\Trademark;
use App\Models\Employee;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class EmployeeTrademarkRemoveRequest extends FormRequest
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
        return ['employees.trademark.remove'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:employees,id,deleted_at,NULL'],
            'trademark_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.Trademark::ITEM_ID.',deleted_at,NULL', 'exists:model_has_subitems,subitem_id,model_type,'.Employee::class.',model_id,'.$this->route('id')],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del empleado',
            'trademark_id' => 'Marca',
        ];
    }

    public function messages(): array
    {
        return [
            'trademark_id.exists' => 'El empleado no tiene esa marca.',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
