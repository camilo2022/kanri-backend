<?php

namespace App\Http\Requests\PickingOrder;

use App\Models\DispatchOrder;
use App\Models\DispatchOrderDetail;
use App\Services\DispatchOrderTransitionService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PickingOrderStoreRequest extends FormRequest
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
        return ['picking_orders.store'];
    }

    public function rules(): array
    {
        return [
            'dispatch_order_id' => ['required', 'integer', 'exists:dispatch_orders,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'dispatch_order_id' => 'Orden de despacho',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $service = app(DispatchOrderTransitionService::class);
            $order = DispatchOrder::findOrFail($this->input('dispatch_order_id'));

            if (! $service->hasHeadquarter($this->user(), $order)) {
                $validator->errors()->add('dispatch_order_id', 'No tienes acceso a la sede de esta orden.');

                return;
            }

            if ($error = $service->statusError($order, DispatchOrder::PICKING)) {
                $validator->errors()->add('dispatch_order_id', $error);

                return;
            }

            if ($order->details()->where('status', DispatchOrderDetail::PICKED)->doesntExist()) {
                $validator->errors()->add('dispatch_order_id', 'La orden no tiene referencias alistadas.');

                return;
            }

            // Una sola persona alista: un solo alistamiento vivo por orden
            if ($live = $order->picking_order) {
                $validator->errors()->add('dispatch_order_id', "Ya existe un alistamiento en curso para esta orden ({$live->status}).");
            }
        });
    }
}
