<?php

namespace App\Http\Requests\Headquarter;

use App\Models\Headquarter;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class HeadquarterRestoreRequest extends FormRequest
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
        return ['headquarters.restore'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', Rule::exists('headquarters', 'id')->whereNotNull('deleted_at')],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $validator->errors()->has('id') && Headquarter::withTrashed()->with('enterprise')->find($this->route('id'))?->enterprise?->trashed()) {
                $validator->errors()->add('id', 'La empresa de la sede está desactivada: restáurala primero.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la sede',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
