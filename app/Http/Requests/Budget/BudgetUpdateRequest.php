<?php

namespace App\Http\Requests\Budget;

use App\Models\Budget;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class BudgetUpdateRequest extends FormRequest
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
        return ['budgets.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:budgets,id'],
            'quantity' => ['sometimes', 'required', 'integer', 'min:1', 'max:9999999'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del presupuesto',
            'quantity' => 'Cantidad',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $this->hasAny(['quantity'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (app(PartialUpdateService::class)->unchanged(Budget::find($this->route('id')), $this->only(['quantity']))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
