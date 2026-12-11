<?php

namespace App\Http\Requests\Assistant\Chat;

use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class AssistantChatAttachmentRequest extends FormRequest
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
            'message_id' => ['required', 'string', 'max:64'],
            'index' => ['required', 'integer', 'min:0', 'max:2'],
        ];
    }

    public function attributes(): array
    {
        return [
            'message_id' => 'Mensaje',
            'index' => 'Adjunto',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'message_id' => $this->route('message_id'),
            'index' => $this->route('index'),
        ]);
    }
}
