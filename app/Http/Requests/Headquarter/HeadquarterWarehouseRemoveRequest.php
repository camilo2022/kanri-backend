<?php

namespace App\Http\Requests\Headquarter;

use App\Models\Headquarter;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class HeadquarterWarehouseRemoveRequest extends FormRequest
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
        return ['headquarters.warehouse.remove'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:headquarters,id,deleted_at,NULL'],
            'warehouse_id' => ['required', 'integer'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->hasAny(['id', 'warehouse_id'])) {
                return;
            }

            // Solo se puede quitar una bodega que la sede tiene
            $assigned = Headquarter::find($this->route('id'))?->warehouses()->whereKey($this->integer('warehouse_id'))->exists();

            if (! $assigned) {
                $validator->errors()->add('warehouse_id', 'La sede no tiene esta bodega.');
            }
        });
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
