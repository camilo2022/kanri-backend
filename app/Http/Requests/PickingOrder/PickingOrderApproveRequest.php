<?php

namespace App\Http\Requests\PickingOrder;

use App\Models\DispatchOrder;
use App\Models\DispatchOrderDetail;
use App\Models\PickingOrder;
use App\Models\PickingOrderDetail;
use App\Services\DispatchOrderTransitionService;
use App\Services\PermissionService;
use App\Services\PickingOrderService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PickingOrderApproveRequest extends FormRequest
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
        return ['picking_orders.approve', 'picking_orders.lead'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'integer', 'exists:picking_orders,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la orden de alistamiento',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $transitions = app(DispatchOrderTransitionService::class);
            $service = app(PickingOrderService::class);
            $picking = PickingOrder::with(['dispatch_order', 'details' => ['quantities', 'dispatch_order_detail']])->findOrFail($this->input('id'));
            $has = fn (string $name): bool => $this->user()->getDirectPermissions()->contains('name', $name);

            if (! $transitions->hasHeadquarter($this->user(), $picking->dispatch_order)) {
                $validator->errors()->add('id', 'No tienes acceso a la sede de esta orden.');

                return;
            }

            if ($picking->status === PickingOrder::PENDING) {
                // Quien alistó aprueba solo si lo contado es igual a lo filtrado; si no, lo manda a revisión
                if (! $has('picking_orders.approve') || $picking->created_by?->id !== $this->user()->id) {
                    $validator->errors()->add('id', 'Solo quien creó el alistamiento puede aprobarlo mientras está Pendiente.');

                    return;
                }

                if (! $service->matches($picking)) {
                    $validator->errors()->add('id', 'Lo alistado no coincide con lo filtrado: mándelo a revisión.');

                    return;
                }
            } elseif ($picking->status === PickingOrder::REVIEWING) {
                // En revisión aprueba el líder de bodega, con las cantidades que haya
                if (! $has('picking_orders.lead')) {
                    $validator->errors()->add('id', 'El alistamiento está En revisión: solo el líder de bodega puede aprobarlo.');

                    return;
                }
            } else {
                $validator->errors()->add('id', "El alistamiento ya está {$picking->status}.");

                return;
            }

            if ($error = $transitions->statusError($picking->dispatch_order, DispatchOrder::PICKING)) {
                $validator->errors()->add('id', $error);

                return;
            }

            $picked = $picking->details->filter(fn (PickingOrderDetail $detail) => $detail->dispatch_order_detail->status === DispatchOrderDetail::PICKED);

            if ($picked->every(fn (PickingOrderDetail $detail) => (int) $detail->quantities->sum('quantity') === 0)) {
                $validator->errors()->add('id', 'No queda ninguna referencia alistada; cancele la orden de despacho o deje las referencias pendientes.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
