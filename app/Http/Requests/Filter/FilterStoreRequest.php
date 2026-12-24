<?php

namespace App\Http\Requests\Filter;

use App\Models\Employee;
use App\Models\Headquarter;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\Size;
use App\Models\Warehouse;
use App\Services\CollectionService;
use App\Services\FilterService;
use App\Services\InventoryService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class FilterStoreRequest extends FormRequest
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
        return ['filter.store'];
    }

    public function rules(): array
    {
        return [
            'headquarter_id' => ['required', 'integer', 'exists:headquarters,id,deleted_at,NULL', 'exists:model_has_headquarters,headquarter_id,model_type,'.Employee::class.',model_id,'.$this->user()->employee_id],
            'product_id' => ['required', 'integer', 'exists:products,id,deleted_at,NULL'],
            'details' => ['required', 'array', 'min:1'],
            'details.*.order_detail_id' => ['required', 'integer', 'distinct', 'exists:order_details,id'],
            'details.*.quantities' => ['required', 'array', 'min:1'],
            'details.*.quantities.*.size_id' => ['required', 'integer', 'exists:subitems,id,deleted_at,NULL'],
            'details.*.quantities.*.quantity' => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'headquarter_id' => 'Sede',
            'product_id' => 'Referencia',
            'details' => 'Pedidos',
            'details.*.order_detail_id' => 'Referencia del pedido',
            'details.*.quantities' => 'Tallas',
            'details.*.quantities.*.size_id' => 'Talla',
            'details.*.quantities.*.quantity' => 'Cantidad',
        ];
    }

    public function messages(): array
    {
        return [
            'headquarter_id.exists' => 'No tienes acceso a la sede indicada.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (! app(CollectionService::class)->current()) {
                $validator->errors()->add('headquarter_id', 'No hay una colección vigente para la fecha de hoy.');

                return;
            }

            $product = Product::with('trademark.sizes')->findOrFail($this->input('product_id'));
            $trademark_sizes = ($product->trademark?->sizes ?? collect())->pluck('id');
            $warehouses = app(InventoryService::class)->employeeWarehouseIds($this->integer('headquarter_id'), $this->user()->employee);
            $details = OrderDetail::with('order')->whereIn('id', collect($this->input('details'))->pluck('order_detail_id'))->get()->keyBy('id');
            $requested = [];

            foreach ($this->input('details') as $index => $item) {
                $detail = $details[$item['order_detail_id']];
                $field = "details.{$index}.order_detail_id";

                if ($detail->product_id !== $product->id) {
                    $validator->errors()->add($field, 'La referencia del pedido no es la que se está filtrando.');

                    continue;
                }

                if ($detail->status !== OrderDetail::APPROVED) {
                    $validator->errors()->add($field, 'Solo se filtran referencias aprobadas.');

                    continue;
                }

                if ($detail->order->headquarter_id !== $this->integer('headquarter_id')
                    || $detail->order->status_seller !== Order::APPROVED
                    || $detail->order->status_managed !== Order::APPROVED) {
                    $validator->errors()->add($field, 'El pedido debe ser de la sede y estar aprobado por el vendedor y por cartera (los autorizados no se filtran).');

                    continue;
                }

                if (! $warehouses->contains($detail->warehouse_id)) {
                    $validator->errors()->add($field, 'La bodega de la referencia no es de la sede o no la tienes asignada.');

                    continue;
                }

                // Las tallas se crean aunque sean 0, pero entre todas deben sumar como mínimo 1 unidad
                if (collect($item['quantities'])->sum('quantity') < 1) {
                    $validator->errors()->add("details.{$index}.quantities", 'La suma de las unidades de todas las tallas de la referencia debe ser como mínimo 1.');

                    continue;
                }

                // Las tallas son las de la marca de la referencia y no se repiten
                $sizes = collect($item['quantities'])->pluck('size_id');

                if ($sizes->unique()->count() !== $sizes->count()) {
                    $validator->errors()->add("details.{$index}.quantities", 'Una talla se repite en la referencia.');

                    continue;
                }

                if ($sizes->diff($trademark_sizes)->isNotEmpty()) {
                    $validator->errors()->add("details.{$index}.quantities", 'Las tallas deben ser las de la marca de la referencia.');

                    continue;
                }

                foreach ($item['quantities'] as $quantity) {
                    $requested[$detail->warehouse_id][(int) $quantity['size_id']] = ($requested[$detail->warehouse_id][(int) $quantity['size_id']] ?? 0) + (int) $quantity['quantity'];
                }
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // Por bodega: alcanzan las unidades de cada talla y la curva que queda es vendible
            foreach ($requested as $warehouse_id => $units) {
                $warehouse = Warehouse::findOrFail($warehouse_id);
                $available = app(FilterService::class)->inventory($product, $warehouse, Headquarter::findOrFail($this->integer('headquarter_id')))['available'];

                $short = collect($units)->filter(fn ($quantity, $size_id) => $quantity > $available->get($size_id, 0))->keys();

                if ($short->isNotEmpty()) {
                    $validator->errors()->add('details', 'No hay unidades disponibles en la bodega '.$warehouse->name.', tallas: '.Size::whereIn('id', $short)->pluck('name')->implode(', ').'.');

                    continue;
                }

                if ($broken = app(InventoryService::class)->curveError($available, $units)) {
                    $validator->errors()->add('details', $warehouse->name.': '.$broken);
                }
            }
        });
    }
}
