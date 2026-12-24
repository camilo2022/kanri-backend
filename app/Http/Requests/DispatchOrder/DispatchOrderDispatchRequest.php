<?php

namespace App\Http\Requests\DispatchOrder;

use App\Models\DispatchOrder;
use App\Models\DispatchOrderDetail;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class DispatchOrderDispatchRequest extends FormRequest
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
        return ['dispatch_orders.dispatch'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'integer', 'exists:dispatch_orders,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la orden de despacho',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $order = DispatchOrder::findOrFail($this->input('id'));

            if (! $this->user()?->employee?->headquarters()->whereKey($order->headquarter_id)->exists()) {
                $validator->errors()->add('id', 'No tienes acceso a la sede de esta orden.');

                return;
            }

            if ($order->status !== DispatchOrder::INVOICING) {
                $validator->errors()->add('id', 'La orden de despacho no está '.DispatchOrder::INVOICING." (está {$order->status}).");

                return;
            }

            // Se despacha con las facturas registradas y verificadas en su sistema, la transportadora y la guía
            $invoices = collect(data_get($order->settings, 'invoices', []));

            if ($invoices->isEmpty()) {
                $validator->errors()->add('id', 'Registre las facturas antes de despachar.');

                return;
            }

            if ($invoices->contains(fn ($invoice) => empty($invoice['verified']))) {
                $validator->errors()->add('id', 'Todas las facturas deben estar verificadas antes de despachar.');

                return;
            }

            if (blank($order->carrier_id) || blank($order->guide)) {
                $validator->errors()->add('id', 'Registre la transportadora y la guía antes de despachar.');

                return;
            }

            if ($order->details()->where('status', DispatchOrderDetail::INVOICED)->doesntExist()) {
                $validator->errors()->add('id', 'La orden no tiene referencias facturadas.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
