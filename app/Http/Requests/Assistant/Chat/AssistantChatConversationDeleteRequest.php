<?php

namespace App\Http\Requests\Assistant\Chat;

use App\Services\AssistantChatService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class AssistantChatConversationDeleteRequest extends FormRequest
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
            'id' => ['required', 'string', 'max:36'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // Con Blessi respondiendo en la conversación no se borra: el turno guardaría mensajes de una conversación que ya no existe
            if ((new AssistantChatService)->answering($this->user()) === $this->input('id')) {
                $validator->errors()->add('id', 'Blessi está respondiendo en esta conversación. Espera a que termine o detén la respuesta.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'id' => 'Conversación',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
