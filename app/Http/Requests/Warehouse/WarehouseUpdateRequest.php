<?php

namespace App\Http\Requests\Warehouse;

use App\Models\Warehouse;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class WarehouseUpdateRequest extends FormRequest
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
        return ['warehouses.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,item_id,'.Warehouse::ITEM_ID],
            'name' => ['sometimes', 'required', 'uppercase', 'string', 'min:3', 'max:50', 'unique:subitems,name,'.$this->route('id').',id,item_id,'.Warehouse::ITEM_ID],
            'description' => ['sometimes', 'required', 'uppercase', 'string', 'max:255'],
            'settings' => ['sometimes', 'required', 'array'],
            'settings.code' => ['required_with:settings', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
            'settings.bulk_upload' => ['nullable', 'boolean'],
            'settings.syncs' => ['nullable', 'array'],
            'settings.syncs.*.system' => ['required', 'string', 'in:siesa,tns', 'distinct'],
            'settings.syncs.*.code' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la bodega',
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
            if (! $this->hasAny(['name', 'description', 'settings'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $record = Warehouse::find($this->route('id'));

            if (app(PartialUpdateService::class)->unchanged($record, $this->only(['name', 'description', 'settings']))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');

                return;
            }

            if (! $this->filled('settings.code')) {
                return;
            }

            $exists = Warehouse::withTrashed()
                ->where('settings->code', $this->input('settings.code'))
                ->whereKeyNot($this->route('id'))
                ->exists();

            if ($exists) {
                $validator->errors()->add('settings.code', 'El código ya se encuentra registrado.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
