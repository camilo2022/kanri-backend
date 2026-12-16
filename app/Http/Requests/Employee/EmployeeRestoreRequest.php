<?php

namespace App\Http\Requests\Employee;

use App\Models\Employee;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class EmployeeRestoreRequest extends FormRequest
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
        return ['employees.restore'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', Rule::exists('employees', 'id')->whereNotNull('deleted_at')],
            'person_id' => ['nullable', 'exists:people,id,deleted_at,NULL'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del empleado',
            'person_id' => 'Persona del empleado',
        ];
    }

    public function messages(): array
    {
        return [
            'person_id.exists' => 'La persona de este empleado está eliminada. Restaura primero a la persona.',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('id'),
            'person_id' => Employee::withTrashed()->find($this->route('id'))?->person_id,
        ]);
    }
}
