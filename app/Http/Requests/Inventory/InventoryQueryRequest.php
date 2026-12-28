<?php

namespace App\Http\Requests\Inventory;

use App\Models\Employee;
use App\Models\Warehouse;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class InventoryQueryRequest extends FormRequest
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

    // Quien arma el detalle de un pedido consulta las unidades sin otro permiso
    public function permissions(): array
    {
        return ['inventories.query', 'orders.store', 'orders.details.store', 'orders.details.store.seller', 'orders.details.store.managed'];
    }

    public function rules(): array
    {
        return [
            'headquarter_id' => ['required', 'integer', 'exists:headquarters,id,deleted_at,NULL', 'exists:model_has_headquarters,headquarter_id,model_type,'.Employee::class.',model_id,'.$this->user()->employee_id],
            'warehouse_id' => ['required', 'integer', 'exists:subitems,id,deleted_at,NULL', 'exists:model_has_headquarters,model_id,model_type,'.Warehouse::class.',headquarter_id,'.$this->integer('headquarter_id'), 'exists:model_has_subitems,subitem_id,model_type,'.Employee::class.',model_id,'.$this->user()->employee_id],
            'product_id' => ['required', 'integer', 'exists:products,id,deleted_at,NULL'],
        ];
    }

    public function attributes(): array
    {
        return [
            'headquarter_id' => 'Sede',
            'warehouse_id' => 'Bodega',
            'product_id' => 'Referencia',
        ];
    }

    public function messages(): array
    {
        return [
            'headquarter_id.exists' => 'No tienes acceso a la sede indicada.',
            'warehouse_id.exists' => 'La bodega no es de la sede o no la tienes asignada.',
        ];
    }
}
