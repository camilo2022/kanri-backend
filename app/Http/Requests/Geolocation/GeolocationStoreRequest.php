<?php

namespace App\Http\Requests\Geolocation;

use App\Models\Geolocation;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class GeolocationStoreRequest extends FormRequest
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
        return ['geolocations.store'];
    }

    public function rules(): array
    {
        return [
            'points' => ['required', 'array', 'min:1', 'max:500'],
            'points.*.type' => ['required', 'string', 'in:'.implode(',', Geolocation::types())],
            'points.*.latitude' => ['required', 'numeric', 'between:-90,90'],
            'points.*.longitude' => ['required', 'numeric', 'between:-180,180'],
            'points.*.accuracy' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'points.*.recorded_at' => ['required', 'date_format:Y-m-d H:i:s', 'before_or_equal:now'],
        ];
    }

    public function attributes(): array
    {
        return [
            'points' => 'Puntos',
            'points.*.type' => 'Tipo',
            'points.*.latitude' => 'Latitud',
            'points.*.longitude' => 'Longitud',
            'points.*.accuracy' => 'Precisión',
            'points.*.recorded_at' => 'Fecha y hora del punto',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (! $this->user()->employee_id) {
                $validator->errors()->add('points', 'Tu usuario no es de un empleado.');
            }
        });
    }
}
