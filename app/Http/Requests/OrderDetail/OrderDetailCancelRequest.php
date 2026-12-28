<?php

namespace App\Http\Requests\OrderDetail;

use App\Models\OrderDetail;
use App\Models\Order;
use App\Services\OrderDetailTransitionService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class OrderDetailCancelRequest extends FormRequest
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
        $order = OrderDetail::find($this->route('id'))?->order;

        $user = $this->user();
        $has = fn (string $name): bool => $user->getDirectPermissions()->contains('name', $name);

        return app(PermissionService::class)->authorize($this->user(), $this->permissions())
            && (! $order || $has('orders.details.cancel') || ($has('orders.details.cancel.seller') && $order->status_seller === Order::PENDING && $order->created_by?->id === $user->id) || ($has('orders.details.cancel.managed') && $order->status_seller === Order::APPROVED));
    }

    public function permissions(): array
    {
        return ['orders.details.cancel', 'orders.details.cancel.seller', 'orders.details.cancel.managed'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:order_details,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la referencia del pedido',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $detail = OrderDetail::findOrFail($this->input('id'));
            $error = app(OrderDetailTransitionService::class)->check($detail, OrderDetail::CANCELLED);

            if ($error) {
                $validator->errors()->add('id', $error);
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
