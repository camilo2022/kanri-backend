<?php

namespace App\Http\Requests\OrderDetail;

use App\Models\Order;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class OrderDetailFindRequest extends FormRequest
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
        return ['orders.all', 'orders.seller', 'orders.managed'];
    }

    // Pedidos que el usuario puede ver: todos, los que creó o los aprobados por el vendedor
    public function visibleOrders(Builder $orders): Builder
    {
        $user = $this->user();
        $has = fn (string $name): bool => $user->getDirectPermissions()->contains('name', $name);

        if ($has('orders.all')) {
            return $orders;
        }

        if (! $has('orders.seller') && ! $has('orders.managed')) {
            return $orders->whereRaw('1 = 0');
        }

        return $orders->where(function (Builder $visible) use ($has, $user) {
            $visible->when($has('orders.seller'), fn (Builder $q) => $q->orWhereHas('created_by', fn (Builder $seller) => $seller->whereKey($user->id)))
                ->when($has('orders.managed'), fn (Builder $q) => $q->orWhere('status_seller', Order::APPROVED));
        });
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

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
