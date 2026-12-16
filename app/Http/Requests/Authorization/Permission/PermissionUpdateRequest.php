<?php

namespace App\Http\Requests\Authorization\Permission;

use App\Models\Permission;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;


class PermissionUpdateRequest extends FormRequest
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
        return ['authorization.permissions.update'];
    }

    public function rules(): array
    {
        return [
            'role_id' => ['sometimes', 'required', 'numeric', 'exists:roles,id'],
            'id' => ['required', 'exists:permissions,id'],
            'name' => ['sometimes', 'required', 'string', 'unique:permissions,name,'.$this->route('id').',id', 'max:80', 'regex:/^[a-z._]+$/'],
            'title' => ['sometimes', 'required', 'string', 'unique:permissions,title,'.$this->route('id').',id', 'max:100'],
            'description' => ['sometimes', 'required', 'string', 'no_html', 'unique:permissions,description,'.$this->route('id').',id', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'regex' => 'Formato inválido. Solo permite letras minúsculas, punto y guion bajo.',
        ];
    }

    public function attributes(): array
    {
        return [
            'role_id' => 'Identificador del rol',
            'id' => 'Identificador del permiso',
            'name' => 'Nombre del permiso',
            'title' => 'Título del permiso',
            'description' => 'Descripción del permiso',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $this->hasAny(['role_id', 'name', 'title', 'description'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $permission = Permission::with('roles')->find($this->route('id'));

            // El nombre técnico lo exigen las rutas en sus Requests: cambiarlo dejaría sin acceso a quien lo tiene
            if ($this->has('name') && $this->input('name') !== $permission->name) {
                $validator->errors()->add('name', 'El nombre técnico de un permiso no se puede cambiar; edita el título o la descripción.');

                return;
            }

            if (app(PartialUpdateService::class)->unchanged($permission, $this->only(['role_id', 'name', 'title', 'description']), ['role_id' => $permission->roles->first()?->id])) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
