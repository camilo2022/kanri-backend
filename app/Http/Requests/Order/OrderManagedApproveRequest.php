<?php

namespace App\Http\Requests\Order;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class OrderManagedApproveRequest extends FormRequest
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
            && (! $order || $has('orders.managed_approve') || ($has('orders.managed_approve.seller') && $order->created_by?->id === $user->id) || ($has('orders.managed_approve.managed') && $order->status_seller === Order::APPROVED));
    }

    public function permissions(): array
    {
        return ['orders.managed_approve', 'orders.managed_approve.seller', 'orders.managed_approve.managed'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:orders,id'],
            'observation_managed' => ['nullable', 'string', 'max:1000'],
            'partial' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del pedido',
            'observation_managed' => 'Observación de cartera',
            'partial' => 'Aprobado parcial',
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

            // Aprobar o autorizar también continúa una aprobación parcial
            if (! in_array($order->status_managed, [Order::PENDING, Order::APPROVED, Order::AUTHORIZED], true)) {
                $validator->errors()->add('id', 'El pedido ya fue gestionado por cartera.');

                return;
            }

        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
