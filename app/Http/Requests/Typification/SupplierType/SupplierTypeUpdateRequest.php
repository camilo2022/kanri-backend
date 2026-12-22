<?php

namespace App\Http\Requests\Typification\SupplierType;

use App\Models\SupplierType;
use App\Services\PermissionService;
use App\Services\PartialUpdateService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class SupplierTypeUpdateRequest extends FormRequest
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
        return ['supplier_types.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,item_id,'.SupplierType::ITEM_ID],
            'name' => ['sometimes', 'required', 'string', 'min:4', 'max:50', 'uppercase', 'unique:subitems,name,'.$this->route('id').',id,item_id,'.SupplierType::ITEM_ID],
            'description' => ['sometimes', 'required', 'uppercase', 'string', 'max:255', 'unique:subitems,description,'.$this->route('id').',id,item_id,'.SupplierType::ITEM_ID],
            'settings' => ['sometimes', 'required', 'array'],
            'settings.has_person' => ['required_with:settings', 'boolean'],
            'settings.has_account_bank' => ['required_with:settings', 'boolean'],
            'settings.in_production_order' => ['required_with:settings', 'boolean'],
            'settings.paragraph' => ['nullable', 'required_if:settings.in_production_order,true', 'in:production'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'Nombre',
            'description' => 'Descripción',
            'settings' => 'Configuraciones',
            'settings.has_person' => 'Indicador de datos de persona',
            'settings.has_account_bank' => 'Indicador de datos de bancarios',
            'settings.in_production_order' => 'Indicador de orden de producción',
            'settings.paragraph' => 'Indicador de apartado al que pertenece en la orden de producción',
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

            $record = \App\Models\SupplierType::find($this->route('id'));

            if (app(PartialUpdateService::class)->unchanged($record, $this->only(['name', 'description', 'settings']))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');

                return;
            }

            if (empty($this->settings['in_production_order'])) {
                return;
            }

            $exist = SupplierType::where('id', '!=', $this->route('id'))
                ->get()
                ->first(function ($supplie_type) {
                    $settings = $supplie_type->settings;

                    return ! empty($settings->in_production_order)
                        && $settings->paragraph === ($this->settings['paragraph'] ?? null);
                });

            if ($exist) {
                $validator->errors()->add(
                    'settings.paragraph',
                    'Ya existe un tipo de proveedor configurado con este apartado. Solo puede existir uno por apartado.'
                );
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);

        $settings = $this->input('settings');

        if (is_array($settings) && ! filter_var($settings['in_production_order'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            unset($settings['paragraph']);
            $this->merge(['settings' => $settings]);
        }
    }
}
