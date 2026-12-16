<?php

namespace App\Http\Requests\Assistant\Chat;

use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class AssistantChatRunCancelRequest extends FormRequest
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
        return ['assistant.chat'];
    }

    public function rules(): array
    {
        return [
            'run_id' => ['required', 'string', 'max:64'],
        ];
    }

    public function attributes(): array
    {
        return [
            'run_id' => 'Respuesta',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['run_id' => $this->route('run_id')]);
    }
}
