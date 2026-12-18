<?php

namespace App\Http\Requests\Ranking\Level;

use App\Models\Level;
use App\Models\Range;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class LevelRangeAssignRequest extends FormRequest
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
        return ['levels.range.assign'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:subitems,id,item_id,'.Level::ITEM_ID],
            'range_id' => ['required', 'numeric', 'exists:subitems,id,item_id,'.Range::ITEM_ID, 'unique:model_has_subitems,model_id,NULL,NULL,model_type,'.Range::class.',subitem_id,'.$this->route('id')],
        ];
    }

    public function messages(): array
    {
        return [
            'range_id.unique' => 'El rango ya está asignado a este nivel.',
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del nivel',
            'range_id' => 'Identificador del rango',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
