<?php

namespace App\Http\Requests\Zone;

use App\Models\Zone;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ZoneDeleteRequest extends FormRequest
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
        return ['zones.delete'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,deleted_at,NULL,item_id,'.Zone::ITEM_ID],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->has('id')) {
                return;
            }

            // Una zona con subzonas activas no se desactiva: primero se desactivan sus subzonas
            if (Zone::findOrFail($this->route('id'))->subzones()->exists()) {
                $validator->errors()->add('id', 'La zona tiene subzonas activas: desactívalas primero.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la zona',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
