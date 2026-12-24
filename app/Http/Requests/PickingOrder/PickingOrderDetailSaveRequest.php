<?php

namespace App\Http\Requests\PickingOrder;

use App\Models\DispatchOrderDetail;
use App\Models\PickingOrder;
use App\Models\Product;
use App\Services\DispatchOrderTransitionService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PickingOrderDetailSaveRequest extends FormRequest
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
        return ['picking_orders.update', 'picking_orders.lead'];
    }

    public function rules(): array
    {
        return [
            'picking_order_id' => ['required', 'integer', 'exists:picking_orders,id'],
            'dispatch_order_detail_id' => ['required', 'integer', 'exists:dispatch_order_details,id'],
            'size_id' => ['required', 'integer', 'exists:subitems,id'],
            'quantity' => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'picking_order_id' => 'Orden de alistamiento',
            'dispatch_order_detail_id' => 'Referencia de la orden de despacho',
            'size_id' => 'Talla',
            'quantity' => 'Cantidad alistada',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $picking = PickingOrder::with('dispatch_order')->findOrFail($this->input('picking_order_id'));

            if (! app(DispatchOrderTransitionService::class)->hasHeadquarter($this->user(), $picking->dispatch_order)) {
                $validator->errors()->add('picking_order_id', 'No tienes acceso a la sede de esta orden.');

                return;
            }

            // Pendiente lo cuenta quien lo creó; En revisión lo ajusta el líder de bodega
            if ($picking->status === PickingOrder::PENDING) {
                if ($picking->created_by?->id !== $this->user()->id) {
                    $validator->errors()->add('picking_order_id', 'Solo quien creó el alistamiento puede registrar el conteo.');

                    return;
                }
            } elseif ($picking->status === PickingOrder::REVIEWING) {
                if (! $this->user()->getDirectPermissions()->contains('name', 'picking_orders.lead')) {
                    $validator->errors()->add('picking_order_id', 'El alistamiento está En revisión: solo el líder de bodega puede modificarlo.');

                    return;
                }
            } else {
                $validator->errors()->add('picking_order_id', "El alistamiento ya está {$picking->status}.");

                return;
            }

            $line = DispatchOrderDetail::with('order_detail.product.trademark.sizes')->findOrFail($this->input('dispatch_order_detail_id'));

            if ($line->dispatch_order_id !== $picking->dispatch_order_id || $line->status !== DispatchOrderDetail::PICKED) {
                $validator->errors()->add('dispatch_order_detail_id', 'La referencia no está en alistamiento en esta orden.');

                return;
            }

            // Se puede contar de más y agregar una talla que no se filtró, siempre que sea de la marca de la referencia
            $product = $line->order_detail->product;

            if (! ($product->trademark?->sizes ?? collect())->contains('id', $this->integer('size_id'))) {
                $validator->errors()->add('size_id', 'La talla no es de la marca de la referencia.');
            }
        });
    }
}
