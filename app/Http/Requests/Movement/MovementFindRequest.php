<?php

namespace App\Http\Requests\Movement;

use App\Models\Movement;
use App\Services\PermissionService;
use App\Services\ProcessAccessService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class MovementFindRequest extends FormRequest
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
        return ['movements.find'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:movements,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del movimiento',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $movement = Movement::find($this->route('id'));

            if ($movement && ! app(ProcessAccessService::class)->allows($this->user(), [$movement->model_id])) {
                $validator->errors()->add('id', 'No tienes asignado el proceso de este movimiento.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
