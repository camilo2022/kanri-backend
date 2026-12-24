<?php

namespace App\Http\Requests\OrderDetail;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\Trademark;
use App\Models\Size;
use App\Services\InventoryService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class OrderDetailUpdateRequest extends FormRequest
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
            && (! $order || $has('orders.details.update') || ($has('orders.details.update.seller') && $order->created_by?->id === $user->id) || ($has('orders.details.update.managed') && $order->status_seller === Order::APPROVED));
    }

    public function permissions(): array
    {
        return ['orders.details.update', 'orders.details.update.seller', 'orders.details.update.managed'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:order_details,id'],
            'quantities' => ['required', 'array', 'min:1'],
            'quantities.*.size_id' => ['required', 'integer', 'exists:subitems,id,deleted_at,NULL'],
            'quantities.*.quantity' => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la referencia del pedido',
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

            $detail = OrderDetail::findOrFail($this->input('id'));
            if (! in_array($detail->status, [OrderDetail::PENDING, OrderDetail::APPROVED, OrderDetail::SOLD_OUT]) || $detail->order->status_seller !== Order::PENDING) {
                $validator->errors()->add('id', 'Solo se edita una referencia pendiente, aprobada o agotada de un pedido pendiente.');

                return;
            }

            $product_id = $detail->product_id;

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
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $sent = collect($this->input('quantities'))->mapWithKeys(fn ($item) => [(int) $item['size_id'] => (int) $item['quantity']])->sortKeys()->all();

            if ($sent === $detail->quantities()->pluck('quantity', 'size_id')->map(fn ($q) => (int) $q)->sortKeys()->all()) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');

                return;
            }

            // Debe haber unidades disponibles en la bodega de la referencia
            $short = app(InventoryService::class)->shortSizes($detail->order->headquarter_id, $detail->warehouse_id, $product_id, $sent, $detail->order_id);

            if ($short) {
                $validator->errors()->add('quantities', 'No hay unidades disponibles en las tallas: '.Size::whereIn('id', $short)->pluck('name')->implode(', ').'.');
            } elseif ($broken = app(InventoryService::class)->brokenCurve($detail->order->headquarter_id, $detail->warehouse_id, $product_id, $sent, $detail->order_id)) {
                $validator->errors()->add('quantities', $broken);
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
