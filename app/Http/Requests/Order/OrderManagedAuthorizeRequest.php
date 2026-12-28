<?php

namespace App\Http\Requests\Order;

use App\Models\Order;
use App\Services\OrderDetailTransitionService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class OrderManagedAuthorizeRequest extends FormRequest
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
            && (! $order || $has('orders.managed_authorize') || ($has('orders.managed_authorize.seller') && $order->created_by?->id === $user->id) || ($has('orders.managed_authorize.managed') && $order->status_seller === Order::APPROVED));
    }

    public function permissions(): array
    {
        return ['orders.managed_authorize', 'orders.managed_authorize.seller', 'orders.managed_authorize.managed'];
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

                return;
            }

            // Un pedido ya aprobado no pasa a autorizado
            if (in_array($order->status_managed, [Order::APPROVED, Order::AUTHORIZED], true)) {
                $validator->errors()->add('id', 'El pedido ya fue aprobado por cartera.');

                return;
            }

            if (app(OrderDetailTransitionService::class)->approvable($order)->isEmpty()) {
                $validator->errors()->add('id', 'El pedido no tiene referencias por autorizar.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
