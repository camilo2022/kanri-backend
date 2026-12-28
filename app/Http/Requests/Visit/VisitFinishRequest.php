<?php

namespace App\Http\Requests\Visit;

use App\Models\Order;
use App\Models\Visit;
use App\Services\VisitService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class VisitFinishRequest extends FormRequest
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
        return ['visits.finish'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:visits,id,deleted_at,NULL'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'status' => ['required', 'string', 'in:'.implode(',', [Visit::EFFECTIVE, Visit::INEFFECTIVE])],
            'observation' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la visita',
            'latitude' => 'Latitud',
            'longitude' => 'Longitud',
            'status' => 'Resultado de la visita',
            'observation' => 'Observación',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $visit = Visit::findOrFail($this->input('id'));

            if (! in_array($visit->status, [Visit::IN_PROGRESS, Visit::EFFECTIVE], true) || $visit->ended_at) {
                $validator->errors()->add('id', 'Solo se puede cerrar una visita en curso.');

                return;
            }

            if ($error = app(VisitService::class)->ownerError($visit, $this->user())) {
                $validator->errors()->add('id', $error);

                return;
            }

            // El resultado de la visita de un vendedor lo dan sus pedidos: con pedido es efectiva y sin pedido, inefectiva
            if ($visit->employee->zones()->exists()) {
                $has_orders = $visit->orders()->where('status_seller', '<>', Order::CANCELLED)->exists();

                if ($this->input('status') === Visit::EFFECTIVE && ! $has_orders) {
                    $validator->errors()->add('status', 'La visita solo es efectiva si tiene un pedido.');
                } elseif ($this->input('status') === Visit::INEFFECTIVE && $has_orders) {
                    $validator->errors()->add('status', 'La visita tiene un pedido, así que no puede ser inefectiva.');
                }
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
