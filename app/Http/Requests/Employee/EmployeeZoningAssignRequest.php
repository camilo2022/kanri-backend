<?php

namespace App\Http\Requests\Employee;

use App\Models\Subzone;
use App\Models\Employee;
use App\Models\Zone;
use App\Services\PermissionService;
use App\Services\EmployeeZoningService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class EmployeeZoningAssignRequest extends FormRequest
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
        return ['employees.zoning.assign'];
    }

    public function rules(): array
    {
        $item_id = match ($this->input('model_type')) {
            Zone::class => Zone::ITEM_ID,
            Subzone::class => Subzone::ITEM_ID,
            default => null,
        };

        return [
            'id' => ['required', 'numeric', 'exists:employees,id,deleted_at,NULL'],
            'model_type' => ['required', 'string', 'in:'.implode(',', [Zone::class, Subzone::class])],
            'model_id' => ['required', 'integer', ...($item_id ? ['exists:subitems,id,item_id,'.$item_id.',deleted_at,NULL'] : [])],
        ];
    }

    public function messages(): array
    {
        return [
            'model_id.exists' => 'El elemento seleccionado no existe.',
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del empleado',
            'model_type' => 'Tipo de modelo',
            'model_id' => 'Identificador del elemento',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // Si la zona maneja subzonas hay que seleccionar la subzona (con ella queda también la zona)
            if ($this->input('model_type') === Zone::class && Zone::findOrFail($this->input('model_id'))->settings?->subzones) {
                $validator->errors()->add('model_id', 'La zona tiene subzonas: selecciona la subzona.');

                return;
            }

            // Solo se asigna lo que atienden las sedes del empleado
            if (! app(EmployeeZoningService::class)->allowedIds(Employee::findOrFail($this->input('id')), $this->input('model_type'))->contains((int) $this->input('model_id'))) {
                $validator->errors()->add('model_id', 'Las sedes del empleado no atienden esta zona o subzona.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
