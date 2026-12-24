<?php

namespace App\Http\Requests\Filter;

use App\Models\Employee;
use App\Models\Warehouse;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class FilterReferencesRequest extends FormRequest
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
        return ['filter.references'];
    }

    public function rules(): array
    {
        return [
            'headquarter_id' => ['required', 'integer', 'exists:headquarters,id,deleted_at,NULL', 'exists:model_has_headquarters,headquarter_id,model_type,'.Employee::class.',model_id,'.$this->user()->employee_id],
            'product_id' => ['nullable', 'integer', 'exists:products,id,deleted_at,NULL'],
            'warehouse_ids' => ['required', 'array', 'min:1'],
            'warehouse_ids.*' => ['integer', 'distinct', 'exists:subitems,id,deleted_at,NULL', 'exists:model_has_headquarters,model_id,model_type,'.Warehouse::class.',headquarter_id,'.$this->integer('headquarter_id'), 'exists:model_has_subitems,subitem_id,model_type,'.Employee::class.',model_id,'.$this->user()->employee_id],
        ];
    }

    public function attributes(): array
    {
        return [
            'headquarter_id' => 'Sede',
            'product_id' => 'Referencia',
            'warehouse_ids' => 'Bodegas',
            'warehouse_ids.*' => 'Bodega',
        ];
    }

    public function messages(): array
    {
        return [
            'headquarter_id.exists' => 'No tienes acceso a la sede indicada.',
            'warehouse_ids.*.exists' => 'Todas las bodegas deben ser de la sede y estar asignadas a ti.',
        ];
    }
}
