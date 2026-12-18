<?php

namespace App\Http\Requests\Navegation\Module;

use App\Models\Module;
use App\Models\Submodule;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ModuleUpdateRequest extends FormRequest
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
        return ['navegation.modules.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:modules,id'],
            'name' => ['sometimes', 'required', 'string', 'max:18', 'unique:modules,name,'.$this->route('id').',id', 'regex:/^[A-Za-zÁÉÍÓÚáéíóúÑñ]+(?:\.?\s[A-Za-zÁÉÍÓÚáéíóúÑñ]+)*$/'],
            'icon' => ['sometimes', 'required', 'string', 'max:40', 'regex:/^Fa([A-Z][a-zA-Z0-9]*|[0-9][a-zA-Z0-9]*)$/'],
            'has_submodules' => ['sometimes', 'boolean'],
            'url' => ['sometimes', 'nullable', 'string', 'max:40', 'unique:modules,url,'.$this->route('id').',id', 'unique:submodules,url', 'regex:/^\/[a-z_]+(\/[a-z_]+)*\/?$/'],
            'permission_id' => ['sometimes', 'nullable', 'numeric', 'exists:permissions,id', 'unique:modules,permission_id,'.$this->route('id').',id', 'unique:submodules,permission_id'],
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
            if (! $this->hasAny(['name', 'icon', 'has_submodules', 'url', 'permission_id'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $record = Module::find($this->route('id'));

            $has_submodules = $this->has('has_submodules') ? $this->boolean('has_submodules') : $record->has_submodules;
            $values = [
                'url' => $this->has('url') ? $this->input('url') : $record->url,
                'permission_id' => $this->has('permission_id') ? $this->input('permission_id') : $record->permission_id,
            ];

            foreach ($values as $field => $value) {
                if ($has_submodules && filled($value)) {
                    $validator->errors()->add($field, 'Debe ir vacío cuando el módulo tiene submódulos.');
                }

                if (! $has_submodules && blank($value)) {
                    $validator->errors()->add($field, 'Es obligatorio cuando el módulo es una página directa.');
                }
            }

            $has_submodules_trashed = Submodule::withTrashed()->where('module_id', $record->id)->exists();

            if ($has_submodules_trashed && ! $has_submodules) {
                $validator->errors()->add('has_submodules', 'Una página directa no puede tener submódulos, ni siquiera eliminados.');
            } elseif ($has_submodules_trashed && $has_submodules !== $record->has_submodules) {
                $validator->errors()->add('has_submodules', 'No se puede cambiar porque el módulo tiene o tuvo submódulos.');
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (app(PartialUpdateService::class)->unchanged($record, $this->only(['name', 'icon', 'has_submodules', 'url', 'permission_id']))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');

                return;
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
