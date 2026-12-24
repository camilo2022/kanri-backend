<?php

namespace App\Http\Requests\Typification\StopType;

use App\Models\StopType;
use App\Services\PermissionService;
use App\Services\PartialUpdateService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StopTypeUpdateRequest extends FormRequest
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
        return ['stop_types.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,item_id,'.StopType::ITEM_ID],
            'name' => ['sometimes', 'required', 'uppercase', 'string', 'min:4', 'max:50', 'unique:subitems,name,'.$this->route('id').',id,item_id,'.StopType::ITEM_ID],
            'description' => ['sometimes', 'required', 'uppercase', 'string', 'max:255', 'unique:subitems,description,'.$this->route('id').',id,item_id,'.StopType::ITEM_ID],
            'settings' => ['sometimes', 'required', 'array'],
            'settings.has_defined_time_range' => ['required_with:settings', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del tipo de parada',
            'name' => 'Nombre',
            'description' => 'Descripción',
            'settings.has_defined_time_range' => 'Tiene rango de tiempo definido',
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

            $record = \App\Models\StopType::find($this->route('id'));

            if ($this->has('settings.has_defined_time_range')
                && $this->boolean('settings.has_defined_time_range') !== (bool) data_get($record?->settings, 'has_defined_time_range', false)
                && $record?->stops()->withTrashed()->exists()) {
                $validator->errors()->add('settings.has_defined_time_range', 'No se puede cambiar: el tipo ya tiene paradas.');

                return;
            }

            if (app(PartialUpdateService::class)->unchanged($record, $this->only(['name', 'description', 'settings']))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');

                return;
            }

        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
