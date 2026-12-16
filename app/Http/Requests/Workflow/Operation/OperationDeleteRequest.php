<?php

namespace App\Http\Requests\Workflow\Operation;

use App\Models\Operation;
use App\Services\PermissionService;
use App\Services\WorkflowDeactivationService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class OperationDeleteRequest extends FormRequest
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
        return ['workflow.processes.subprocesses.operations.delete'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,deleted_at,NULL,item_id,' . Operation::ITEM_ID],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->has('id')) {
                return;
            }

            $error = app(WorkflowDeactivationService::class)->blocker(Operation::findOrFail($this->route('id')));

            if ($error) {
                $validator->errors()->add('id', $error);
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
