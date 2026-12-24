<?php

namespace App\Http\Requests\Typification\Typology;

use App\Models\Process;
use App\Models\Typology;
use App\Services\PermissionService;
use App\Services\PartialUpdateService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class TypologyUpdateRequest extends FormRequest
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
        return ['typologies.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,item_id,'.Typology::ITEM_ID],
            'name' => ['sometimes', 'required', 'uppercase', 'string', 'min:4', 'max:50', 'unique:subitems,name,'.$this->route('id').',id,item_id,'.Typology::ITEM_ID],
            'description' => ['sometimes', 'required', 'uppercase', 'string', 'max:255', 'unique:subitems,description,'.$this->route('id').',id,item_id,'.Typology::ITEM_ID],
            'settings' => ['sometimes', 'required', 'array'],
            'settings.code' => ['required_with:settings', 'numeric', 'no_leading_zero', 'digits_between:2,5', 'unique:subitems,settings->code,'.$this->route('id').',id,item_id,'.Typology::ITEM_ID],
            'processes' => ['sometimes', 'required', 'array'],
            'processes.*' => ['required', 'integer', 'exists:subitems,id,item_id,'.Process::ITEM_ID],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la tipología',
            'name' => 'Nombre',
            'description' => 'Descripción',
            'settings' => 'Configuraciones',
            'settings.code' => 'Código',
            'processes' => 'Procesos',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $this->hasAny(['name', 'description', 'settings', 'processes'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $record = \App\Models\Typology::find($this->route('id'));

            if (app(PartialUpdateService::class)->unchanged($record, $this->only(['name', 'description', 'settings', 'processes']), ['processes' => $record?->processes()->pluck('subitems.id')->all()])) {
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
