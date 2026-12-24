<?php

namespace App\Http\Requests\Inventory;

use App\Models\Employee;
use App\Models\Warehouse;
use App\Services\InventoryService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class InventoryUploadRequest extends FormRequest
{
    /** Filas ya leídas y validadas del archivo. */
    public array $rows = [];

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
        return ['inventories.upload'];
    }

    public function rules(): array
    {
        return [
            'headquarter_id' => ['required', 'integer', 'exists:headquarters,id,deleted_at,NULL', 'exists:model_has_headquarters,headquarter_id,model_type,'.Employee::class.',model_id,'.$this->user()->employee_id],
            'warehouse_id' => ['required', 'integer', 'exists:subitems,id,deleted_at,NULL', 'exists:model_has_headquarters,model_id,model_type,'.Warehouse::class.',headquarter_id,'.$this->integer('headquarter_id'), 'exists:model_has_subitems,subitem_id,model_type,'.Employee::class.',model_id,'.$this->user()->employee_id],
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:20480'],
        ];
    }

    public function attributes(): array
    {
        return [
            'headquarter_id' => 'Sede',
            'warehouse_id' => 'Bodega',
            'file' => 'Archivo',
        ];
    }

    public function messages(): array
    {
        return [
            'headquarter_id.exists' => 'No tienes acceso a la sede indicada.',
            'warehouse_id.exists' => 'La bodega no es de la sede o no la tienes asignada.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $inventory = app(InventoryService::class);

            if (! Warehouse::find($this->integer('warehouse_id'))->settings?->bulk_upload) {
                $validator->errors()->add('warehouse_id', 'A la bodega no se le permite la carga masiva de inventario.');

                return;
            }

            $read = $inventory->readUpload($this->file('file'));

            foreach (array_slice($read['errors'], 0, 50) as $error) {
                $validator->errors()->add('file', $error);
            }

            $this->rows = $read['rows'];
        });
    }
}
