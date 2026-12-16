<?php

namespace App\Http\Requests\Authorization\Role;

use App\Models\Role;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class RoleUpdateRequest extends FormRequest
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
        return ['authorization.roles.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:roles,id'],
            'name' => ['sometimes', 'required', 'string', 'unique:roles,name,' . $this->route('id') . ',id', 'max:80', 'regex:/^[a-z_]+$/'],
            'title' => ['sometimes', 'required', 'string', 'unique:roles,title,' . $this->route('id') . ',id', 'max:100'],
            'description' => ['sometimes', 'required', 'string', 'no_html', 'unique:roles,description,' . $this->route('id') . ',id', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'regex' => 'Formato inválido. Solo permite letras minúsculas y sin espacios.',
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del rol',
            'name' => 'Nombre del rol',
            'title' => 'Título del rol',
            'description' => 'Descripción del rol'
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $this->hasAny(['name', 'title', 'description'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $role = Role::find($this->route('id'));

            if ($this->has('name') && in_array($role->name, Role::NAMED_IN_CODE, true) && $this->input('name') !== $role->name) {
                $validator->errors()->add('name', 'El nombre técnico de este rol lo usa el código y no se puede cambiar; edita el título o la descripción.');

                return;
            }

            if (app(PartialUpdateService::class)->unchanged($role, $this->only(['name', 'title', 'description']))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
