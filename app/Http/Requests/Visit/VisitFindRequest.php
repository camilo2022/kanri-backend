<?php

namespace App\Http\Requests\Visit;

use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class VisitFindRequest extends FormRequest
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
        return ['visits.find', 'visits.find.seller'];
    }

    // Visitas que el usuario puede ver: todas o solo las de su ruta
    public function visibleVisits(Builder $visits): Builder
    {
        $user = $this->user();
        $has = fn (string $name): bool => $user->getDirectPermissions()->contains('name', $name);

        return $has('visits.find') ? $visits : $visits->where('employee_id', $user->employee_id);
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:visits,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la visita',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
