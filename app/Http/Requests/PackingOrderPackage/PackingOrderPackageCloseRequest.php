<?php

namespace App\Http\Requests\PackingOrderPackage;

use App\Models\PackingOrder;
use App\Models\PackingOrderPackage;
use App\Services\DispatchOrderTransitionService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PackingOrderPackageCloseRequest extends FormRequest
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
        return ['packing_orders.packages.close'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'integer', 'exists:packing_order_packages,id'],
            'weight' => ['required', 'numeric', 'gt:0', 'max:999999.99'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del paquete',
            'weight' => 'Peso (kg)',
        ];
    }

    public function messages(): array
    {
        return [
            'weight.gt' => 'El peso debe ser mayor que cero.',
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
                $validator->errors()->add('id', 'Solo quien creó el empaque puede cerrar paquetes.');

                return;
            }

            if ($package->status !== PackingOrderPackage::OPEN) {
                $validator->errors()->add('id', 'El paquete ya está cerrado.');

                return;
            }

            if ($package->details()->doesntExist()) {
                $validator->errors()->add('id', 'Un paquete vacío no se cierra.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
