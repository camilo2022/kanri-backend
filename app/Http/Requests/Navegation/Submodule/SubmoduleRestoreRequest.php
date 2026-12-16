<?php

namespace App\Http\Requests\Navegation\Submodule;

use App\Models\Module;
use App\Models\Submodule;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class SubmoduleRestoreRequest extends FormRequest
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
        return ['navegation.modules.submodules.restore'];
    }

    public function rules(): array
    {
        return [
            'id' => [
                'required',
                Rule::exists('submodules', 'id')->whereNotNull('deleted_at'),
            ],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del Submódulo.',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $submodule = Submodule::withTrashed()->find($this->route('id'));

            if (! Module::withTrashed()->find($submodule->module_id)->has_submodules) {
                $validator->errors()->add('id', 'No se puede restaurar: su módulo es una página directa y no puede tener submódulos.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
