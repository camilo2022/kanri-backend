<?php

namespace App\Http\Requests\PackingOrderPackage;

use App\Models\PackageType;
use App\Models\PackingOrder;
use App\Models\PackingOrderPackage;
use App\Services\DispatchOrderTransitionService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PackingOrderPackageStoreRequest extends FormRequest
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
        return ['packing_orders.packages.store'];
    }

    public function rules(): array
    {
        return [
            'packing_order_id' => ['required', 'integer', 'exists:packing_orders,id'],
            'package_type_id' => ['required', 'integer', 'exists:subitems,id,deleted_at,NULL,item_id,'.PackageType::ITEM_ID],
        ];
    }

    public function attributes(): array
    {
        return [
            'packing_order_id' => 'Orden de empaque',
            'package_type_id' => 'Tipo de empaque',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $packing = PackingOrder::with('dispatch_order')->findOrFail($this->input('packing_order_id'));

            if (! app(DispatchOrderTransitionService::class)->hasHeadquarter($this->user(), $packing->dispatch_order)) {
                $validator->errors()->add('packing_order_id', 'No tienes acceso a la sede de esta orden.');

                return;
            }

            if ($packing->status !== PackingOrder::PENDING) {
                $validator->errors()->add('packing_order_id', "El empaque ya está {$packing->status}.");

                return;
            }

            if ($packing->created_by?->id !== $this->user()->id) {
                $validator->errors()->add('packing_order_id', 'Solo quien creó el empaque puede abrir paquetes.');

                return;
            }

            // Un solo paquete abierto a la vez
            if ($packing->packages()->where('status', PackingOrderPackage::OPEN)->exists()) {
                $validator->errors()->add('packing_order_id', 'Cierre el paquete abierto antes de abrir otro.');
            }
        });
    }
}
