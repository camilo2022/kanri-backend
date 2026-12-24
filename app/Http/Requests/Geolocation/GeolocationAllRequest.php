<?php

namespace App\Http\Requests\Geolocation;

use App\Models\Geolocation;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class GeolocationAllRequest extends FormRequest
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
        return ['geolocations.all'];
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'numeric', 'exists:employees,id'],
            'type' => ['nullable', 'string', 'in:'.implode(',', Geolocation::types())],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'page' => ['nullable', 'numeric'],
        ];
    }

    public function attributes(): array
    {
        return [
            'employee_id' => 'Empleado',
            'type' => 'Tipo',
            'from' => 'Fecha inicial',
            'to' => 'Fecha final',
            'per_page' => 'Registros por pagina.',
            'page' => 'N° de pagina.',
        ];
    }
}
