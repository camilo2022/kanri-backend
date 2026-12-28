<?php

namespace App\Http\Requests\Visit;

use App\Models\Visit;
use App\Services\VisitService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class VisitStartRequest extends FormRequest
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
        return ['visits.start'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:visits,id,deleted_at,NULL'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la visita',
            'latitude' => 'Latitud',
            'longitude' => 'Longitud',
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
                $validator->errors()->add('id', 'Solo se puede iniciar una visita programada.');

                return;
            }

            if ($error = app(VisitService::class)->ownerError($visit, $this->user())) {
                $validator->errors()->add('id', $error);
            }

            if (Visit::where('employee_id', $visit->employee_id)->whereIn('status', [Visit::IN_PROGRESS, Visit::EFFECTIVE])->whereNull('ended_at')->exists()) {
                $validator->errors()->add('id', 'Ya tienes una visita en curso: ciérrala antes de iniciar otra.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
