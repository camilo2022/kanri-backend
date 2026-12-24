<?php

namespace App\Http\Requests\Warehouse;

use App\Models\Warehouse;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class WarehouseStoreRequest extends FormRequest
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
        return ['warehouses.store'];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'uppercase', 'string', 'min:3', 'max:50', 'unique:subitems,name,NULL,id,item_id,'.Warehouse::ITEM_ID],
            'description' => ['required', 'uppercase', 'string', 'max:255'],
            'settings' => ['required', 'array'],
            'settings.code' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
            'settings.bulk_upload' => ['nullable', 'boolean'],
            'settings.syncs' => ['nullable', 'array'],
            'settings.syncs.*.system' => ['required', 'string', 'in:siesa,tns', 'distinct'],
            'settings.syncs.*.code' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'Nombre',
            'description' => 'Descripción',
            'settings' => 'Configuraciones',
            'settings.code' => 'Código',
            'settings.bulk_upload' => 'Carga masiva de inventario',
            'settings.syncs' => 'Sincronizaciones',
            'settings.syncs.*.system' => 'Sistema de sincronización',
            'settings.syncs.*.code' => 'Código de la bodega en el sistema',
        ];
    }

    public function messages(): array
    {
        return [
            'settings.code.regex' => 'El código solo puede tener letras mayúsculas y números.',
            'settings.syncs.*.code.regex' => 'El código de sincronización solo puede tener letras mayúsculas y números.',
            'settings.syncs.*.system.distinct' => 'No puedes repetir el sistema de sincronización.',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->has('settings.code') || ! $this->filled('settings.code')) {
                return;
            }

            $exists = Warehouse::withTrashed()
                ->where('settings->code', $this->input('settings.code'))
                ->exists();

            if ($exists) {
                $validator->errors()->add('settings.code', 'El código ya se encuentra registrado.');
            }
        });
    }
}
