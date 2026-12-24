<?php

namespace App\Http\Requests\PackageType;

use App\Models\PackageType;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PackageTypeUpdateRequest extends FormRequest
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
        return ['package_types.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,item_id,'.PackageType::ITEM_ID],
            'name' => ['sometimes', 'required', 'uppercase', 'string', 'min:3', 'max:50', 'unique:subitems,name,'.$this->route('id').',id,item_id,'.PackageType::ITEM_ID],
            'description' => ['sometimes', 'required', 'uppercase', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del tipo de empaque',
            'name' => 'Nombre',
            'description' => 'Descripción',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $this->hasAny(['name', 'description'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $record = PackageType::find($this->route('id'));

            if (app(PartialUpdateService::class)->unchanged($record, $this->only(['name', 'description']))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
