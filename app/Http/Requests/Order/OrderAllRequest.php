<?php

namespace App\Http\Requests\Order;

use App\Models\Order;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class OrderAllRequest extends FormRequest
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
            'headquarter_id' => ['nullable', 'numeric', 'exists:headquarters,id'],
            'branch_id' => ['nullable', 'numeric', 'exists:branches,id'],
            'created_by' => ['nullable', 'numeric', 'exists:users,id'],
            'status_seller' => ['nullable', 'string', 'in:'.implode(',', Order::statuses())],
            'status_managed' => ['nullable', 'string', 'in:'.implode(',', Order::portfolio_statuses())],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'page' => ['nullable', 'numeric'],
            'search' => ['nullable', 'string', 'max:100'],
            'column' => ['nullable', 'string', 'in:'.implode(',', array_keys(Order::sortable_columns()))],
            'dir' => ['nullable', 'string', 'in:asc,desc'],
        ];
    }

    public function attributes(): array
    {
        return [
            'headquarter_id' => 'Sede',
            'branch_id' => 'Sucursal',
            'created_by' => 'Vendedor',
            'status_seller' => 'Estado del vendedor',
            'status_managed' => 'Estado de gestión',
            'from' => 'Fecha inicial',
            'to' => 'Fecha final',
            'per_page' => 'Registros por pagina.',
            'page' => 'N° de pagina.',
            'search' => 'Filtro de Busqueda.',
            'column' => 'Columna a ordenar.',
            'dir' => 'Sentido del orden.',
        ];
    }
}
