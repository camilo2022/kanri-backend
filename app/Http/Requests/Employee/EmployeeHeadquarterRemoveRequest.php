<?php

namespace App\Http\Requests\Employee;

use App\Models\Employee;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class EmployeeHeadquarterRemoveRequest extends FormRequest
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
        return ['employees.headquarter.remove'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:employees,id,deleted_at,NULL'],
            'headquarter_id' => ['required', 'integer', 'exists:headquarters,id,deleted_at,NULL', 'exists:model_has_headquarters,headquarter_id,model_type,'.Employee::class.',model_id,'.$this->route('id')],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del empleado',
            'headquarter_id' => 'Sede',
        ];
    }

    public function messages(): array
    {
        return [
            'headquarter_id.exists' => 'El empleado no tiene acceso a esta sede.',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
