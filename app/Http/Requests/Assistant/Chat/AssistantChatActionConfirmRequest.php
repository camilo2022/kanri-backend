<?php

namespace App\Http\Requests\Assistant\Chat;

use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class AssistantChatActionConfirmRequest extends FormRequest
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
            'quantities' => ['nullable', 'array', 'max:60'],
            'quantities.*.size_id' => ['required', 'integer'],
            'quantities.*.quantity' => ['required', 'integer', 'min:0', 'max:100000'],
            'observation' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'message_id' => 'Mensaje',
            'ticket' => 'Tarjeta',
            'quantities' => 'Cantidades aceptadas',
            'quantities.*.size_id' => 'Talla',
            'quantities.*.quantity' => 'Cantidad',
            'observation' => 'Observación',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['message_id' => $this->route('message_id')]);
    }
}
