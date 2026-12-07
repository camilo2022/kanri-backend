<?php

namespace App\Http\Requests\User;

use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class UserRestoreRequest extends FormRequest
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
        return ['users.restore'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', Rule::exists('users', 'id')->whereNotNull('deleted_at')],
            'employee_id' => ['nullable', 'exists:employees,id,deleted_at,NULL'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del usuario',
            'employee_id' => 'Empleado del usuario',
        ];
    }

    public function messages(): array
    {
        return [
            'employee_id.exists' => 'El empleado de este usuario está eliminado. Restaura primero al empleado.',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('id'),
            'employee_id' => User::withTrashed()->find($this->route('id'))?->employee_id,
        ]);
    }
}
