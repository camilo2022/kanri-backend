<?php

namespace App\Http\Requests\Workflow\Operation;

use App\Models\Operation;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class OperationRestoreRequest extends FormRequest
{
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Error de validación.',
            'attributes' => $this->attributes(),
            'errors' => $validator->errors()
        ], 422));
    }

    public function authorize(): bool
    {
        return app(PermissionService::class)->authorize($this->user(), $this->permissions());
    }

    public function permissions(): array
    {
        return ['workflow.processes.subprocesses.operations.restore'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', Rule::exists('subitems', 'id')->where('item_id', Operation::ITEM_ID)->whereNotNull('deleted_at')]
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->has('id')) {
                return;
            }

            $subprocess = Operation::onlyTrashed()->find($this->route('id'))?->subprocess()->withTrashed()->first();

            if ($subprocess?->trashed()) {
                $validator->errors()->add('id', 'El subproceso de esta operación está desactivado. Restaura primero el subproceso.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la operación'
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
