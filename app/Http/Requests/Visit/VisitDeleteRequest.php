<?php

namespace App\Http\Requests\Visit;

use App\Models\Visit;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class VisitDeleteRequest extends FormRequest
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
        $visit = Visit::find($this->route('id'));

        $user = $this->user();
        $has = fn (string $name): bool => $user->getDirectPermissions()->contains('name', $name);

        return app(PermissionService::class)->authorize($this->user(), $this->permissions())
            && (! $visit || $has('visits.delete') || $visit->employee_id === $user->employee_id);
    }

    public function permissions(): array
    {
        return ['visits.delete', 'visits.delete.seller'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:visits,id,deleted_at,NULL'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la visita',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $visit = Visit::findOrFail($this->input('id'));

            if ($visit->status !== Visit::PROGRAMMED) {
                $validator->errors()->add('id', 'Solo se puede eliminar una visita programada.');

                return;
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
