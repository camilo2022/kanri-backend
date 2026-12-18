<?php

namespace App\Http\Requests\User;

use App\Models\Trademark;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UserTrademarkRemoveRequest extends FormRequest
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
        return ['users.trademark.remove'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:users,id,deleted_at,NULL'],
            'trademark_id' => ['required', 'integer'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del usuario',
            'trademark_id' => 'Marca',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->hasAny(['id', 'trademark_id'])) {
                return;
            }

            // Solo se puede quitar una marca que el usuario tiene
            if (! User::find($this->route('id'))?->trademarks()->whereKey($this->integer('trademark_id'))->exists()) {
                $validator->errors()->add('trademark_id', 'El usuario no tiene esa marca.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
