<?php

namespace App\Http\Requests\Map;

use App\Models\Subzone;
use App\Models\Zone;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class MapCustomerRequest extends FormRequest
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
        return ['geolocations.all'];
    }

    public function rules(): array
    {
        return [
            'zone_id' => ['nullable', 'integer', 'exists:subitems,id,item_id,'.Zone::ITEM_ID.',deleted_at,NULL'],
            'subzone_id' => ['nullable', 'integer', 'exists:subitems,id,item_id,'.Subzone::ITEM_ID.',deleted_at,NULL'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id,deleted_at,NULL'],
            'company_id' => ['nullable', 'integer', 'exists:companies,id,deleted_at,NULL'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id,deleted_at,NULL'],
        ];
    }

    public function attributes(): array
    {
        return [
            'zone_id' => 'Zona',
            'subzone_id' => 'Subzona',
            'customer_id' => 'Cliente',
            'company_id' => 'Razón social',
            'branch_id' => 'Sucursal',
        ];
    }
}
