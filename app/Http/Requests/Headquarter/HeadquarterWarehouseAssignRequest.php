<?php

namespace App\Http\Requests\Headquarter;

use App\Models\Warehouse;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class HeadquarterWarehouseAssignRequest extends FormRequest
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
        return ['headquarters.warehouse.assign'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:headquarters,id,deleted_at,NULL'],
            'warehouse_id' => ['required', 'integer', 'exists:subitems,id,deleted_at,NULL,item_id,'.Warehouse::ITEM_ID],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la sede',
            'warehouse_id' => 'Bodega',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
