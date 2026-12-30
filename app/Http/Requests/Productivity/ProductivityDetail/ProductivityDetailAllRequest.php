<?php

namespace App\Http\Requests\Productivity\ProductivityDetail;

use App\Models\Productivity;
use App\Services\PermissionService;
use App\Services\ProcessAccessService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Listar los registros de trabajo de un turno activo (ojito de la tabla de turnos).
 */
class ProductivityDetailAllRequest extends FormRequest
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
        return ['productivity.productivity_details.all'];
    }

    public function rules(): array
    {
        return [
            'productivity_id' => ['required', 'exists:productivity,id,deleted_at,NULL'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $access = app(ProcessAccessService::class);
            $access->check($validator, $this->user(), $access->processesOfShift(Productivity::find($this->input('productivity_id'))), 'productivity_id');
        });
    }

    public function attributes(): array
    {
        return [
            'productivity_id' => 'Turno.',
            'per_page' => 'Registros por página.',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['productivity_id' => $this->route('productivity_id')]);
    }
}
