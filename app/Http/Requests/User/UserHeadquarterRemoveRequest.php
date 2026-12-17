<?php

namespace App\Http\Requests\User;

use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UserHeadquarterRemoveRequest extends FormRequest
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
        return ['users.headquarter.remove'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:users,id,deleted_at,NULL'],
            'headquarter_id' => ['required', 'integer'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->hasAny(['id', 'headquarter_id'])) {
                return;
            }

            // Solo se puede quitar una sede que el usuario tiene
            if (! User::find($this->route('id'))?->headquarters()->whereKey($this->integer('headquarter_id'))->exists()) {
                $validator->errors()->add('headquarter_id', 'El usuario no tiene acceso a esta sede.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del usuario',
            'headquarter_id' => 'Sede',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
