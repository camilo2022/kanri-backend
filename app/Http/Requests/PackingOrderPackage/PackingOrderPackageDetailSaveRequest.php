<?php

namespace App\Http\Requests\PackingOrderPackage;

use App\Models\DispatchOrderDetail;
use App\Models\PackingOrder;
use App\Models\PackingOrderPackage;
use App\Services\DispatchOrderTransitionService;
use App\Services\PackingOrderService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PackingOrderPackageDetailSaveRequest extends FormRequest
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
        return ['packing_orders.packages.details.save'];
    }

    public function rules(): array
    {
        return [
            'packing_order_package_id' => ['required', 'integer', 'exists:packing_order_packages,id'],
            'dispatch_order_detail_id' => ['required', 'integer', 'exists:dispatch_order_details,id'],
            'quantities' => ['required', 'array', 'min:1'],
            'quantities.*.size_id' => ['required', 'integer', 'distinct', 'exists:subitems,id'],
            'quantities.*.quantity' => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'packing_order_package_id' => 'Paquete',
            'dispatch_order_detail_id' => 'Referencia de la orden de despacho',
            'quantities' => 'Tallas',
            'quantities.*.size_id' => 'Talla',
            'quantities.*.quantity' => 'Cantidad',
        ];
    }

    public function messages(): array
    {
        return [
            'quantities.*.size_id.distinct' => 'Una talla se repite en la referencia.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $service = app(PackingOrderService::class);
            $package = PackingOrderPackage::with(['packing_order' => ['dispatch_order']])->findOrFail($this->input('packing_order_package_id'));
            $packing = $package->packing_order;

            if (! app(DispatchOrderTransitionService::class)->hasHeadquarter($this->user(), $packing->dispatch_order)) {
                $validator->errors()->add('packing_order_package_id', 'No tienes acceso a la sede de esta orden.');

                return;
            }

            if ($packing->status !== PackingOrder::PENDING) {
                $validator->errors()->add('packing_order_package_id', "El empaque ya está {$packing->status}.");

                return;
            }

            if ($packing->created_by?->id !== $this->user()->id) {
                $validator->errors()->add('packing_order_package_id', 'Solo quien creó el empaque puede empacar referencias.');

                return;
            }

            // Solo con el paquete abierto se agrega o se saca una referencia
            if ($package->status !== PackingOrderPackage::OPEN) {
                $validator->errors()->add('packing_order_package_id', 'El paquete está cerrado: ábralo para cambiar su contenido.');

                return;
            }

            $line = DispatchOrderDetail::with(['quantities' => ['size'], 'order_detail' => ['product']])->findOrFail($this->input('dispatch_order_detail_id'));

            if ($line->dispatch_order_id !== $packing->dispatch_order_id || $line->status !== DispatchOrderDetail::PACKED) {
                $validator->errors()->add('dispatch_order_detail_id', 'La referencia no está en empaque en esta orden.');

                return;
            }

            // Entre todos los paquetes no se empacan más unidades de las alistadas
            $others = $service->packed($packing, $package->id)->get($line->id, collect());

            foreach ($this->input('quantities') as $index => $row) {
                $picked = $line->quantities->firstWhere('size_id', (int) $row['size_id']);

                if (! $picked) {
                    $validator->errors()->add("quantities.{$index}.size_id", 'La talla no es de la referencia alistada.');

                    continue;
                }

                $total = (int) $row['quantity'] + $others->get((int) $row['size_id'], 0);

                if ($total > $picked->quantity) {
                    $validator->errors()->add("quantities.{$index}.quantity", "Se empacan más unidades de las alistadas: {$line->order_detail->product->code} {$picked->size?->name} (alistadas {$picked->quantity}, en paquetes {$total}).");
                }
            }
        });
    }
}
