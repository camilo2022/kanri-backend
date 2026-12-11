<?php

namespace App\Http\Requests\Assistant\Chat;

use App\Services\AssistantChatService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class AssistantChatMessageStoreRequest extends FormRequest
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
            'conversation_id' => ['nullable', 'string', 'max:64'],
            'message' => ['required_without:images', 'nullable', 'string', 'max:2000'],
            'model' => ['nullable', 'string', 'in:'.implode(',', array_keys(config('assistant_chat.models')))],
            'images' => ['nullable', 'array', 'max:'.config('assistant_chat.image_max_count')],
            'images.*' => ['file', 'mimes:jpg,jpeg,png,webp,gif', 'max:'.config('assistant_chat.image_max_kb')],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $conversation_id = $this->input('conversation_id');

            if ($conversation_id && ! $validator->errors()->has('conversation_id') && ! (new AssistantChatService())->ownsConversation($this->user(), $conversation_id)) {
                $validator->errors()->add('conversation_id', 'La conversación no existe.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'conversation_id' => 'Conversación',
            'message' => 'Mensaje',
            'model' => 'Modelo',
            'images' => 'Imágenes',
            'images.*' => 'Imagen',
        ];
    }
}
