<?php

namespace App\Http\Requests\PackingOrderPackage;

use App\Models\PackingOrder;
use App\Models\PackingOrderPackage;
use App\Services\DispatchOrderTransitionService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PackingOrderPackageDetailDeleteRequest extends FormRequest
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
        return ['packing_orders.packages.details.delete'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'integer', 'exists:packing_order_packages,id'],
            'dispatch_order_detail_id' => ['required', 'integer', 'exists:dispatch_order_details,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del paquete',
            'dispatch_order_detail_id' => 'Referencia de la orden de despacho',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $package = PackingOrderPackage::with(['packing_order' => ['dispatch_order']])->findOrFail($this->input('id'));
            $packing = $package->packing_order;

            if (! app(DispatchOrderTransitionService::class)->hasHeadquarter($this->user(), $packing->dispatch_order)) {
                $validator->errors()->add('id', 'No tienes acceso a la sede de esta orden.');

                return;
            }

            if ($packing->status !== PackingOrder::PENDING) {
                $validator->errors()->add('id', "El empaque ya está {$packing->status}.");

                return;
            }

            if ($packing->created_by?->id !== $this->user()->id) {
                $validator->errors()->add('id', 'Solo quien creó el empaque puede sacar referencias.');

                return;
            }

            if ($package->status !== PackingOrderPackage::OPEN) {
                $validator->errors()->add('id', 'El paquete está cerrado: ábralo para cambiar su contenido.');

                return;
            }

            if (! $package->details()->where('dispatch_order_detail_id', $this->input('dispatch_order_detail_id'))->exists()) {
                $validator->errors()->add('dispatch_order_detail_id', 'La referencia no está en el paquete.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
