<?php

namespace App\Http\Requests\OrderDetail;

use App\Models\OrderDetail;
use App\Models\Order;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class OrderDetailAllRequest extends FormRequest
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
            'order_id' => ['nullable', 'numeric', 'exists:orders,id'],
            'status' => ['nullable', 'string', 'in:'.implode(',', OrderDetail::statuses())],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'page' => ['nullable', 'numeric'],
        ];
    }

    public function attributes(): array
    {
        return [
            'order_id' => 'Pedido',
            'status' => 'Estado',
            'per_page' => 'Registros por pagina.',
            'page' => 'N° de pagina.',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
