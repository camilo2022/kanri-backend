<?php

namespace App\Http\Requests\Assistant\Chat;

use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class AssistantChatActionCancelRequest extends FormRequest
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
        return [config('assistant_chat.write.permission')];
    }

    public function rules(): array
    {
        return [
            'message_id' => ['required', 'string', 'max:64'],
            'ticket' => ['required', 'string', 'max:200'],
        ];
    }

    public function attributes(): array
    {
        return [
            'message_id' => 'Mensaje',
            'ticket' => 'Tarjeta',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['message_id' => $this->route('message_id')]);
    }
}
