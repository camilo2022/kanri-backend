<?php

namespace App\Http\Requests\User;

use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UserAuthorizationAssignRequest extends FormRequest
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
        return ['users.authorization.assign'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:users,id'],
            'permission_id' => ['required_without:permission_ids', 'numeric', 'exists:permissions,id', 'unique:model_has_permissions,permission_id,NULL,NULL,model_type,' . User::class . ',model_id,' . $this->route('id')],
            'permission_ids' => ['required_without:permission_id', 'array', 'min:1'],
            'permission_ids.*' => ['numeric', 'distinct', 'exists:permissions,id', 'unique:model_has_permissions,permission_id,NULL,NULL,model_type,' . User::class . ',model_id,' . $this->route('id')]
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del usuario',
            'permission_id' => 'Identificador del permiso',
            'permission_ids' => 'Identificadores de los permisos',
            'permission_ids.*' => 'Identificador del permiso',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
