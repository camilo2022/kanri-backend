<?php

namespace App\Http\Requests\OrderDetail;

use App\Models\Order;
use App\Models\Product;
use App\Models\Size;
use App\Models\Trademark;
use App\Services\InventoryService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class OrderDetailStoreRequest extends FormRequest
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
        $order = Order::find($this->integer('order_id'));

        $user = $this->user();
        $has = fn (string $name): bool => $user->getDirectPermissions()->contains('name', $name);

        return app(PermissionService::class)->authorize($this->user(), $this->permissions())
            && (! $order || $has('orders.details.store') || ($has('orders.details.store.seller') && $order->created_by?->id === $user->id) || ($has('orders.details.store.managed') && $order->status_seller === Order::APPROVED));
    }

    public function permissions(): array
    {
        return ['orders.details.store', 'orders.details.store.seller', 'orders.details.store.managed'];
    }

    public function rules(): array
    {
        return [
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'product_id' => ['required', 'integer', 'exists:products,id,deleted_at,NULL', 'unique:order_details,product_id,NULL,id,order_id,'.$this->integer('order_id')],
            'warehouse_id' => ['required', 'integer', 'exists:subitems,id,deleted_at,NULL'],
            'quantities' => ['required', 'array', 'min:1'],
            'quantities.*.size_id' => ['required', 'integer', 'exists:subitems,id,deleted_at,NULL'],
            'quantities.*.quantity' => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }

    public function messages(): array
    {
        return [
            'product_id.unique' => 'La referencia ya está en el pedido.',
        ];
    }

    public function attributes(): array
    {
        return [
            'order_id' => 'Pedido',
            'product_id' => 'Referencia',
            'warehouse_id' => 'Bodega',
            'quantities' => 'Tallas',
            'quantities.*.size_id' => 'Talla',
            'quantities.*.quantity' => 'Cantidad',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $order = Order::findOrFail($this->input('order_id'));

            if (! $this->user()->employee?->headquarters()->whereKey($order->headquarter_id)->exists()) {
                $validator->errors()->add('order_id', 'No tienes acceso a la sede del pedido.');

                return;
            }

            if ($order->status_seller !== Order::PENDING) {
                $validator->errors()->add('order_id', 'Solo se agregan referencias a un pedido pendiente.');

                return;
            }

            $product_id = $this->input('product_id');

            // Las tallas se crean aunque sean 0, pero entre todas deben sumar como mínimo 1 unidad
            if (collect($this->input('quantities'))->sum('quantity') < 1) {
                $validator->errors()->add('quantities', 'La suma de las unidades de todas las tallas de la referencia debe ser como mínimo 1.');

                return;
            }

            // Las tallas son las de la marca de la referencia y no se repiten
            $sizes = collect($this->input('quantities'))->pluck('size_id');

            if ($sizes->unique()->count() !== $sizes->count()) {
                $validator->errors()->add('quantities', 'Una talla se repite en la referencia.');

                return;
            }

            if (Trademark::find(Product::findOrFail($product_id)->trademark_id)?->sizes()->whereIn('subitems.id', $sizes)->count() !== $sizes->count()) {
                $validator->errors()->add('quantities', 'Las tallas deben ser las de la marca de la referencia.');

                return;
            }

            // La bodega es de la sede del pedido y debe tener unidades disponibles
            if (! app(InventoryService::class)->employeeWarehouseIds($order->headquarter_id, $this->user()->employee)->contains($this->integer('warehouse_id'))) {
                $validator->errors()->add('warehouse_id', 'La bodega no es de la sede del pedido o no la tienes asignada.');

                return;
            }

            $requested = collect($this->input('quantities'))->pluck('quantity', 'size_id')->all();
            $short = app(InventoryService::class)->shortSizes($order->headquarter_id, $this->integer('warehouse_id'), $product_id, $requested);

            if ($short) {
                $names = Size::whereIn('id', $short)->pluck('name')->implode(', ');
                $validator->errors()->add('quantities', 'No hay unidades disponibles en las tallas: '.$names.'.');
            } elseif ($broken = app(InventoryService::class)->brokenCurve($order->headquarter_id, $this->integer('warehouse_id'), $product_id, $requested)) {
                $validator->errors()->add('quantities', $broken);
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
