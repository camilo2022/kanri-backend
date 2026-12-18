<?php

namespace App\Http\Requests\Navegation\Submodule;

use App\Models\Module;
use App\Models\Submodule;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class SubmoduleUpdateRequest extends FormRequest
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
        return ['navegation.modules.submodules.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:submodules,id'],
            'module_id' => ['sometimes', 'required', 'numeric', 'exists:modules,id'],
            'permission_id' => ['sometimes', 'required', 'numeric', 'unique:submodules,permission_id,'.$this->route('id').',id', 'unique:modules,permission_id', 'exists:permissions,id'],
            'name' => ['sometimes', 'required', 'string', 'max:18', 'unique:submodules,name,'.$this->route('id').',id', 'regex:/^[A-Za-zÁÉÍÓÚáéíóúÑñ]+(?:\.?\s[A-Za-zÁÉÍÓÚáéíóúÑñ]+)*$/'],
            'url' => ['sometimes', 'required', 'string', 'max:40', 'unique:submodules,url,'.$this->route('id').',id', 'unique:modules,url', 'regex:/^\/[a-z_]+(\/[a-z_]+)*\/?$/'],
            'icon' => ['sometimes', 'required', 'string', 'max:40', 'regex:/^Fa([A-Z][a-zA-Z0-9]*|[0-9][a-zA-Z0-9]*)$/'],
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
            'module_id' => 'Identificador del módulo',
            'permission_id' => 'Identificador del permiso',
            'name' => 'Nombre del submódulo',
            'url' => 'Ruta del submódulo',
            'icon' => 'Icono del submódulo',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $this->hasAny(['module_id', 'permission_id', 'name', 'url', 'icon'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->has('module_id') && ! Module::withTrashed()->find($this->input('module_id'))->has_submodules) {
                $validator->errors()->add('module_id', 'Este módulo es una página directa y no puede tener submódulos.');

                return;
            }

            if (app(PartialUpdateService::class)->unchanged(Submodule::find($this->route('id')), $this->only(['module_id', 'permission_id', 'name', 'url', 'icon']))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
