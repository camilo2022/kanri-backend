<?php

namespace App\Http\Requests\Employee;

use App\Models\Subzone;
use App\Models\Employee;
use App\Models\Zone;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class EmployeeZoningRemoveRequest extends FormRequest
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
        return ['employees.zoning.remove'];
    }

    public function rules(): array
    {
        $item_id = match ($this->input('model_type')) {
            Zone::class => Zone::ITEM_ID,
            Subzone::class => Subzone::ITEM_ID,
            default => null,
        };

        return [
            'id' => ['required', 'numeric', 'exists:employees,id,deleted_at,NULL'],
            'model_type' => ['required', 'string', 'in:'.implode(',', [Zone::class, Subzone::class])],
            'model_id' => ['required', 'integer', ...($item_id ? ['exists:subitems,id,item_id,'.$item_id.',deleted_at,NULL', 'exists:model_has_subitems,subitem_id,model_type,'.Employee::class.',model_id,'.$this->route('id')] : [])],
        ];
    }

    public function messages(): array
    {
        return [
            'model_id.exists' => 'El elemento no está asignado al empleado seleccionado.',
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del empleado',
            'model_type' => 'Tipo de modelo',
            'model_id' => 'Identificador del elemento',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
