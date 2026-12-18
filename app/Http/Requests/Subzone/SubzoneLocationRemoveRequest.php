<?php

namespace App\Http\Requests\Subzone;

use App\Models\Subzone;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class SubzoneLocationRemoveRequest extends FormRequest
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
        return ['subzones.location.remove'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:subitems,id,deleted_at,NULL,item_id,'.Subzone::ITEM_ID],
            'city_id' => ['required', 'integer', 'exists:cities,id'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->hasAny(['id', 'city_id'])) {
                return;
            }

            // Solo se puede quitar una ciudad que la subzona tiene
            if (! Subzone::findOrFail($this->route('id'))->cities()->whereKey($this->integer('city_id'))->exists()) {
                $validator->errors()->add('city_id', 'La subzona no tiene esta ciudad.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la subzona',
            'city_id' => 'Ciudad',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
