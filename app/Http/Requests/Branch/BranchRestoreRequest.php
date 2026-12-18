<?php

namespace App\Http\Requests\Branch;

use App\Models\Branch;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class BranchRestoreRequest extends FormRequest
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
        return ['branches.restore'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', Rule::exists('branches', 'id')->whereNotNull('deleted_at')],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $validator->errors()->has('id') && Branch::withTrashed()->with('company')->find($this->route('id'))?->company?->trashed()) {
                $validator->errors()->add('id', 'La razón social de la sucursal está desactivada: restáurala primero.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la sucursal',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
