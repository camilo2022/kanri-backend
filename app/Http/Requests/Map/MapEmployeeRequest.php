<?php

namespace App\Http\Requests\Map;

use App\Models\Subzone;
use App\Models\Zone;
use App\Services\PermissionService;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class MapEmployeeRequest extends FormRequest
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
            'zone_id' => ['nullable', 'integer', 'exists:subitems,id,item_id,'.Zone::ITEM_ID.',deleted_at,NULL'],
            'subzone_id' => ['nullable', 'integer', 'exists:subitems,id,item_id,'.Subzone::ITEM_ID.',deleted_at,NULL'],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    public function attributes(): array
    {
        return [
            'zone_id' => 'Zona',
            'subzone_id' => 'Subzona',
            'employee_id' => 'Empleado',
            'from' => 'Fecha inicial',
            'to' => 'Fecha final',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->hasAny(['from', 'to'])) {
                return;
            }

            // El recorrido trae cada punto GPS: se consulta máximo un mes
            if (Carbon::parse($this->input('from'))->diffInDays(Carbon::parse($this->input('to'))) >= 31) {
                $validator->errors()->add('to', 'El rango de fechas no puede pasar de 31 días.');
            }
        });
    }
}
