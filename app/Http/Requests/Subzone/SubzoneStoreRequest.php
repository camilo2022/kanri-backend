<?php

namespace App\Http\Requests\Subzone;

use App\Models\Subzone;
use App\Models\Zone;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class SubzoneStoreRequest extends FormRequest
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
        return ['subzones.store'];
    }

    public function rules(): array
    {
        return [
            'zone_id' => ['required', 'numeric', 'exists:subitems,id,deleted_at,NULL,item_id,'.Zone::ITEM_ID],
            'name' => ['required', 'uppercase', 'string', 'min:3', 'max:50', 'unique:subitems,name,NULL,id,item_id,'.Subzone::ITEM_ID],
            'description' => ['required', 'uppercase', 'string', 'max:255'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->has('zone_id')) {
                return;
            }

            // Solo se crean subzonas en una zona que las admite
            if (! Zone::findOrFail($this->integer('zone_id'))->settings?->subzones) {
                $validator->errors()->add('zone_id', 'La zona no admite subzonas.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'zone_id' => 'Zona',
            'name' => 'Nombre',
            'description' => 'Descripción',
        ];
    }
}
