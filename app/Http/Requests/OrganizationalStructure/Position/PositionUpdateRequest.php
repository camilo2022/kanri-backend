<?php

namespace App\Http\Requests\OrganizationalStructure\Position;

use App\Models\Area;
use App\Models\Position;
use App\Services\PermissionService;
use App\Services\PartialUpdateService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PositionUpdateRequest extends FormRequest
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
        return ['organizational_structure.areas.positions.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,item_id,' . Position::ITEM_ID],
            'area_id' => ['sometimes', 'required', 'exists:subitems,id,item_id,' . Area::ITEM_ID],
            'name' => ['sometimes', 'required', 'string', 'uppercase', 'min:4', 'max:50', 'unique:subitems,name,' . $this->route('id') . ',id,item_id,' . Position::ITEM_ID],
            'description' => ['sometimes', 'required', 'uppercase', 'string', 'max:255', 'unique:subitems,description,'.$this->route('id').',id,item_id,'.Position::ITEM_ID]
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del cargo',
            'area_id' => 'Identificador del área',
            'name' => 'Nombre',
            'description' => 'Descripción'
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $this->hasAny(['area_id', 'name', 'description'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $record = \App\Models\Position::find($this->route('id'));

            if (app(PartialUpdateService::class)->unchanged($record, $this->only(['area_id', 'name', 'description']), ['area_id' => $record?->area()->pluck('subitems.id')->first()])) {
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
