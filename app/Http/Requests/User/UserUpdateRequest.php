<?php

namespace App\Http\Requests\User;

use App\Models\User;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UserUpdateRequest extends FormRequest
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
        return ['users.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:users,id'],
            'employee_id' => ['sometimes', 'required', 'numeric', 'exists:employees,id,deleted_at,NULL', 'unique:users,employee_id,' . $this->route('id') . ',id'],
            'password' => ['bail', 'nullable', 'string', 'min:10', 'max:72', 'regex:~^(?=.*\p{Ll})(?=.*\p{Lu})(?=.*\d)(?=.*[@$!%*#?&._-]).{10,}$~u', 'confirmed'],
            'password_confirmation' => ['bail', 'nullable', 'string', 'min:10', 'max:72', 'regex:~^(?=.*\p{Ll})(?=.*\p{Lu})(?=.*\d)(?=.*[@$!%*#?&._-]).{10,}$~u',]
        ];
    }

    public function messages(): array
    {
        return [
            'regex' => "Formato inválido:\n- Al menos una letra mayúscula.\n- Al menos una letra minúscula.\n- Al menos un número.\n- Al menos un carácter especial.",
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del usuario',
            'employee_id' => 'Empleado',
            'password' => 'Contraseña del usuario',
            'password_confirmation' => 'Confirmación contraseña del usuario',
        ];
    }

    /**
     * Edición parcial: el empleado solo cambia si llega (y no se puede vaciar: el usuario siempre tiene uno) y la contraseña
     * solo si se escribe una nueva distinta de la actual; ausente, vacía o igual a la actual cuenta como no enviada.
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $this->has('employee_id') && ! $this->filled('password')) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $user = User::find($this->route('id'));
            $employee_changed = $this->has('employee_id') && $this->integer('employee_id') !== (int) $user->employee_id;

            if (! $employee_changed && ! $this->changesPassword($user)) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    private function changesPassword(?User $user): bool
    {
        return $this->filled('password') && ! ($user && Hash::check($this->input('password'), $user->password));
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }

    protected function passedValidation()
    {
        // Qué cambia lo decide el servidor: la contraseña igual a la actual no se vuelve a guardar ni revoca las sesiones
        $this->merge(['change_password' => $this->changesPassword(User::find($this->route('id')))]);
    }
}
