<?php

namespace App\Http\Requests\Order;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Services\InventoryService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class OrderSellerApproveRequest extends FormRequest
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
            && (! $order || $has('orders.seller_approve') || ($has('orders.seller_approve.seller') && $order->created_by?->id === $user->id) || ($has('orders.seller_approve.managed') && $order->status_seller === Order::APPROVED));
    }

    public function permissions(): array
    {
        return ['orders.seller_approve', 'orders.seller_approve.seller', 'orders.seller_approve.managed'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:orders,id'],
            'sold_out' => ['nullable', 'array', 'min:1'],
            'sold_out.*' => ['integer', 'distinct'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del pedido',
            'sold_out' => 'Referencias agotadas',
            'sold_out.*' => 'Referencia agotada',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $order = Order::findOrFail($this->input('id'));
            if ($order->status_seller !== Order::PENDING) {
                $validator->errors()->add('id', 'Solo se puede aprobar un pedido pendiente.');
            } elseif ($this->filled('sold_out') && $order->details()->whereIn('id', $this->input('sold_out'))->where('status', OrderDetail::PENDING)->count() !== count($this->input('sold_out'))) {
                $validator->errors()->add('sold_out', 'Todas las referencias agotadas deben ser pendientes de este pedido.');
            } elseif (collect(app(InventoryService::class)->approvalStatuses($order, $this->input('sold_out', [])))->every(fn ($status) => $status === OrderDetail::SOLD_OUT)) {
                $validator->errors()->add('id', 'Todas las referencias están agotadas, cancela el pedido.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
