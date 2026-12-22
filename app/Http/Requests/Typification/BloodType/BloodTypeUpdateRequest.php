<?php

namespace App\Http\Requests\Typification\BloodType;

use App\Models\BloodType;
use App\Services\PermissionService;
use App\Services\PartialUpdateService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class BloodTypeUpdateRequest extends FormRequest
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
        return ['blood_types.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,item_id,' . BloodType::ITEM_ID],
            'name' => ['sometimes', 'required', 'regex:/^(A|B|AB|O)[+-]$/', 'string', 'min:2', 'max:50', 'unique:subitems,name,' . $this->route('id') . ',id,item_id,' . BloodType::ITEM_ID],
            'description' => ['sometimes', 'required', 'uppercase', 'string', 'max:255', 'unique:subitems,description,'.$this->route('id').',id,item_id,'.BloodType::ITEM_ID]
        ];
    }

    public function messages(): array
    {
        return [
            'regex' => 'Formato Inválido. Es un tipo de sangre no válido.',
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del tipo de sangre',
            'name' => 'Nombre',
            'description' => 'Descripción'
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $this->hasAny(['name', 'description'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $record = \App\Models\BloodType::find($this->route('id'));

            if (app(PartialUpdateService::class)->unchanged($record, $this->only(['name', 'description']))) {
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
