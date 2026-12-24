<?php

namespace App\Http\Requests\Headquarter;

use App\Models\Subzone;
use App\Models\Headquarter;
use App\Models\Zone;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class HeadquarterZoningRemoveRequest extends FormRequest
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
        return ['headquarters.zoning.remove'];
    }

    public function rules(): array
    {
        $item_id = match ($this->input('model_type')) {
            Zone::class => Zone::ITEM_ID,
            Subzone::class => Subzone::ITEM_ID,
            default => null,
        };

        return [
            'id' => ['required', 'numeric', 'exists:headquarters,id,deleted_at,NULL'],
            'model_type' => ['required', 'string', 'in:'.implode(',', [Zone::class, Subzone::class])],
            'model_id' => ['required', 'integer', ...($item_id ? ['exists:subitems,id,item_id,'.$item_id.',deleted_at,NULL', 'exists:model_has_headquarters,model_id,model_type,'.$this->input('model_type').',headquarter_id,'.$this->route('id')] : [])],
        ];
    }

    public function messages(): array
    {
        return [
            'model_id.exists' => 'El elemento no está asignado a la sede seleccionada.',
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la sede',
            'model_type' => 'Tipo de modelo',
            'model_id' => 'Identificador del elemento',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
