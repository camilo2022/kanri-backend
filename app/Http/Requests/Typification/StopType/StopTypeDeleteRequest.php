<?php

namespace App\Http\Requests\Typification\StopType;

use App\Models\StopType;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StopTypeDeleteRequest extends FormRequest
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
        return ['stop_types.delete'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,deleted_at,NULL,item_id,'.StopType::ITEM_ID],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $validator->errors()->has('id') && StopType::find($this->route('id'))?->stops()->where('subitems.settings->waiting_units', true)->exists()) {
                $validator->errors()->add('id', 'Este tipo tiene la parada que el sistema usa para la espera automática de unidades: no se puede desactivar.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del tipo de parada',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
