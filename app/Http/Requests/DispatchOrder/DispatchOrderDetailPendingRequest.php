<?php

namespace App\Http\Requests\DispatchOrder;

use App\Models\DispatchOrderDetail;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class DispatchOrderDetailPendingRequest extends FormRequest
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
        return ['dispatch_orders.details.pending'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'integer', 'exists:dispatch_order_details,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la referencia de la orden de despacho',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $line = DispatchOrderDetail::with('dispatch_order')->findOrFail($this->input('id'));
            $order = $line->dispatch_order;

            if (! $this->user()?->employee?->headquarters()->whereKey($order->headquarter_id)->exists()) {
                $validator->errors()->add('id', 'No tienes acceso a la sede de esta orden.');

                return;
            }

            // En cualquier momento hasta que se registren las facturas
            if (! in_array($line->status, DispatchOrderDetail::committing_statuses(), true)) {
                $validator->errors()->add('id', "Una referencia {$line->status} no pasa a Pendiente.");

                return;
            }

            // Con facturas registradas ya nada cambia
            if (collect(data_get($order->settings, 'invoices', []))->isNotEmpty()) {
                $validator->errors()->add('id', "La orden de despacho {$order->consecutive} ya tiene facturas registradas; ya no se puede cambiar.");
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
