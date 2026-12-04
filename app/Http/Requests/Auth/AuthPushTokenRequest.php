<?php

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class AuthPushTokenRequest extends FormRequest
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
        return true;
    }

    public function rules(): array
    {
        return [
            'push_token' => ['required', 'string', 'max:255', 'regex:/^Expo(nent)?PushToken\[[A-Za-z0-9_-]+\]$/'],
            'platform' => ['required', 'string', 'in:android,ios'],
        ];
    }

    public function attributes(): array
    {
        return [
            'push_token' => 'Token de notificaciones del celular',
            'platform' => 'Plataforma del celular',
        ];
    }

    public function messages(): array
    {
        return [
            'push_token.regex' => 'El token de notificaciones no es válido.',
        ];
    }
}
