<?php

namespace App\Http\Requests\Order;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class OrderSellerCancelRequest extends FormRequest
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
            && (! $order || $has('orders.seller_cancel') || ($has('orders.seller_cancel.seller') && $order->created_by?->id === $user->id) || ($has('orders.seller_cancel.managed') && $order->status_seller === Order::APPROVED));
    }

    public function permissions(): array
    {
        return ['orders.seller_cancel', 'orders.seller_cancel.seller', 'orders.seller_cancel.managed'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:orders,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del pedido',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $order = Order::findOrFail($this->input('id'));
            if ($order->status_seller === Order::CANCELLED) {
                $validator->errors()->add('id', 'El pedido ya está cancelado.');
            } elseif ($order->details()->where('status', OrderDetail::DISPATCHED)->exists()) {
                $validator->errors()->add('id', 'El pedido tiene referencias despachadas: no se puede cancelar.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
