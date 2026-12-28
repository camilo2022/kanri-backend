<?php

namespace App\Http\Requests\Order;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Services\DispatchOrderTransitionService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class OrderManagedCancelRequest extends FormRequest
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
        $order = Order::find($this->route('id'));

        $user = $this->user();
        $has = fn (string $name): bool => $user->getDirectPermissions()->contains('name', $name);

        return app(PermissionService::class)->authorize($this->user(), $this->permissions())
            && (! $order || $has('orders.managed_cancel') || ($has('orders.managed_cancel.seller') && $order->created_by?->id === $user->id) || ($has('orders.managed_cancel.managed') && $order->status_seller === Order::APPROVED));
    }

    public function permissions(): array
    {
        return ['orders.managed_cancel', 'orders.managed_cancel.seller', 'orders.managed_cancel.managed'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:orders,id'],
            'observation_managed' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del pedido',
            'observation_managed' => 'Observación de cartera',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $order = Order::findOrFail($this->input('id'));
            if ($order->status_seller !== Order::APPROVED) {
                $validator->errors()->add('id', 'Cartera gestiona solo los pedidos aprobados por el vendedor.');
            } elseif (! in_array($order->status_managed, [Order::PENDING, Order::SUSPENDED, Order::APPROVED, Order::AUTHORIZED], true)) {
                $validator->errors()->add('id', 'El pedido ya fue gestionado por cartera.');
            } elseif ($error = app(DispatchOrderTransitionService::class)->managedOrderError($order, [OrderDetail::PENDING, OrderDetail::APPROVED, OrderDetail::COMMITTED, OrderDetail::SUSPENDED])) {
                $validator->errors()->add('id', $error);
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
