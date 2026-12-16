<?php

namespace App\Http\Requests\Workflow\Subprocess;

use App\Models\Subprocess;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class SubprocessRestoreRequest extends FormRequest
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
        return ['workflow.processes.subprocesses.restore'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', Rule::exists('subitems', 'id')->where('item_id', Subprocess::ITEM_ID)->whereNotNull('deleted_at')]
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->has('id')) {
                return;
            }

            $process = Subprocess::onlyTrashed()->find($this->route('id'))?->process()->withTrashed()->first();

            if ($process?->trashed()) {
                $validator->errors()->add('id', 'El proceso de este subproceso está desactivado. Restaura primero el proceso.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de proceso'
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
