<?php

namespace App\Http\Requests\Navegation\Module;

use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ModuleStoreRequest extends FormRequest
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
        return ['navegation.modules.store'];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:18', 'unique:modules,name', 'regex:/^[A-Za-zÁÉÍÓÚáéíóúÑñ]+(?:\.?\s[A-Za-zÁÉÍÓÚáéíóúÑñ]+)*$/'],
            'icon' => ['required', 'string', 'max:40', 'regex:/^Fa([A-Z][a-zA-Z0-9]*|[0-9][a-zA-Z0-9]*)$/'],
            'has_submodules' => ['sometimes', 'boolean'],
            'url' => ['nullable', 'string', 'max:40', 'unique:modules,url', 'unique:submodules,url', 'regex:/^\/[a-z_]+(\/[a-z_]+)*\/?$/'],
            'permission_id' => ['nullable', 'numeric', 'exists:permissions,id', 'unique:modules,permission_id', 'unique:submodules,permission_id'],
        ];
    }

    public function messages(): array
    {
        return [
            'regex' => 'Formato inválido.',
            'name.regex' => 'Usa solo letras y espacios; no se permiten números ni símbolos.',
            'url.regex' => 'Usa letras minúsculas, guion bajo y barras, sin guion medio ni números, por ejemplo /tipos_bota.',
            'icon.regex' => 'Debe ser el nombre de un ícono, por ejemplo FaHome.',
            'url.unique' => 'Esta dirección ya está en uso por un módulo o submódulo.',
            'permission_id.unique' => 'Este permiso ya está asignado a un módulo o submódulo.',
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'Nombre del módulo',
            'icon' => 'Icono del módulo',
            'has_submodules' => 'Tiene submódulos',
            'url' => 'Dirección del módulo',
            'permission_id' => 'Permiso del módulo',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $has_submodules = $this->boolean('has_submodules', true);

            foreach (['url', 'permission_id'] as $field) {
                if ($has_submodules && filled($this->input($field))) {
                    $validator->errors()->add($field, 'Debe ir vacío cuando el módulo tiene submódulos.');
                }

                if (! $has_submodules && blank($this->input($field))) {
                    $validator->errors()->add($field, 'Es obligatorio cuando el módulo es una página directa.');
                }
            }
        });
    }
}
