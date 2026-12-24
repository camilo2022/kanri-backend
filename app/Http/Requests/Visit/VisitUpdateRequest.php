<?php

namespace App\Http\Requests\Visit;

use App\Models\Visit;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class VisitUpdateRequest extends FormRequest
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
            && (! $visit || $has('visits.update') || $visit->employee_id === $user->employee_id);
    }

    public function permissions(): array
    {
        return ['visits.update', 'visits.update.seller'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:visits,id,deleted_at,NULL'],
            'scheduled_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la visita',
            'scheduled_date' => 'Fecha programada',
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
                $validator->errors()->add('id', 'Solo se puede cambiar una visita programada.');

                return;
            }

            if (app(PartialUpdateService::class)->unchanged($visit, $this->only(['scheduled_date']))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
