<?php

namespace App\Http\Requests\Inventory;

use App\Models\Employee;
use App\Models\Inventory;
use App\Models\Warehouse;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class InventoryAllRequest extends FormRequest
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
        return ['inventories.all'];
    }

    public function rules(): array
    {
        return [
            'headquarter_id' => ['required', 'integer', 'exists:headquarters,id,deleted_at,NULL', 'exists:model_has_headquarters,headquarter_id,model_type,'.Employee::class.',model_id,'.$this->user()->employee_id],
            'warehouse_id' => ['nullable', 'integer', 'exists:subitems,id,deleted_at,NULL', 'exists:model_has_headquarters,model_id,model_type,'.Warehouse::class.',headquarter_id,'.$this->integer('headquarter_id'), 'exists:model_has_subitems,subitem_id,model_type,'.Employee::class.',model_id,'.$this->user()->employee_id],
            'product_id' => ['nullable', 'integer', 'exists:products,id,deleted_at,NULL'],
            'size_id' => ['nullable', 'integer', 'exists:subitems,id,deleted_at,NULL'],
            'color_id' => ['nullable', 'integer', 'exists:subitems,id,deleted_at,NULL'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'page' => ['nullable', 'numeric'],
            'search' => ['nullable', 'string', 'max:100'],
            'column' => ['nullable', 'string', 'in:'.implode(',', array_keys(Inventory::sortable_columns()))],
            'dir' => ['nullable', 'string', 'in:asc,desc'],
        ];
    }

    public function attributes(): array
    {
        return [
            'headquarter_id' => 'Sede',
            'warehouse_id' => 'Bodega',
            'product_id' => 'Referencia',
            'size_id' => 'Talla',
            'color_id' => 'Color',
            'per_page' => 'Registros por pagina.',
            'page' => 'N° de pagina.',
            'search' => 'Filtro de Busqueda.',
            'column' => 'Columna a ordenar.',
            'dir' => 'Sentido del orden.',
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
