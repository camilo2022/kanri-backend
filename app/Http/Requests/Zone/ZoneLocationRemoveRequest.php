<?php

namespace App\Http\Requests\Zone;

use App\Models\Zone;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ZoneLocationRemoveRequest extends FormRequest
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
        return ['zones.location.remove'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:subitems,id,deleted_at,NULL,item_id,'.Zone::ITEM_ID],
            'city_id' => ['required', 'integer', 'exists:cities,id'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->hasAny(['id', 'city_id'])) {
                return;
            }

            // Solo se puede quitar una ciudad que la zona tiene
            if (! Zone::findOrFail($this->route('id'))->cities()->whereKey($this->integer('city_id'))->exists()) {
                $validator->errors()->add('city_id', 'La zona no tiene esta ciudad.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la zona',
            'city_id' => 'Ciudad',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
