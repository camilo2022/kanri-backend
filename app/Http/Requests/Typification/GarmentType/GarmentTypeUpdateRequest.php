<?php

namespace App\Http\Requests\Typification\GarmentType;

use App\Models\GarmentType;
use App\Services\PermissionService;
use App\Services\PartialUpdateService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class GarmentTypeUpdateRequest extends FormRequest
{
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Error de validación.',
            'attributes' => $this->attributes(),
            'errors' => $validator->errors()
        ], 422));
    }

    public function authorize(): bool
    {
        return app(PermissionService::class)->authorize($this->user(), $this->permissions());
    }

    public function permissions(): array
    {
        return ['garment_types.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,item_id,' . GarmentType::ITEM_ID],
            'name' => ['sometimes', 'required', 'uppercase', 'string', 'min:4', 'max:50', 'unique:subitems,name,' . $this->route('id') . ',id,item_id,' . GarmentType::ITEM_ID],
            'description' => ['sometimes', 'required', 'uppercase', 'string', 'max:255', 'unique:subitems,description,'.$this->route('id').',id,item_id,'.GarmentType::ITEM_ID],
            'settings' => ['sometimes', 'required', 'array'],
            'settings.code' => ['required_with:settings', 'numeric', 'no_leading_zero', 'digits_between:2,5'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del tipo de prenda',
            'name' => 'Nombre',
            'description' => 'Descripción',
            'settings' => 'Configuraciones',
            'settings.code' => 'Código',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $this->hasAny(['name', 'description', 'settings'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            if ($this->filled('settings.code') && ! $validator->errors()->has('settings.code')) {
                $exists = GarmentType::withTrashed()
                    ->where('settings->code', $this->input('settings.code'))
                    ->whereKeyNot($this->route('id'))
                    ->exists();

                if ($exists) {
                    $validator->errors()->add(
                        'settings.code',
                        __('validation.unique')
                    );
                }
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $record = \App\Models\GarmentType::find($this->route('id'));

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
