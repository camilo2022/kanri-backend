<?php

namespace App\Http\Requests\PackingOrder;

use App\Models\DispatchOrder;
use App\Models\PackingOrder;
use App\Models\PackingOrderPackage;
use App\Services\DispatchOrderTransitionService;
use App\Services\PackingOrderService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PackingOrderApproveRequest extends FormRequest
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
        return ['packing_orders.approve'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'integer', 'exists:packing_orders,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la orden de empaque',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $service = app(PackingOrderService::class);
            $transitions = app(DispatchOrderTransitionService::class);
            $packing = PackingOrder::with('dispatch_order')->findOrFail($this->input('id'));

            if (! $transitions->hasHeadquarter($this->user(), $packing->dispatch_order)) {
                $validator->errors()->add('id', 'No tienes acceso a la sede de esta orden.');

                return;
            }

            if ($packing->status !== PackingOrder::PENDING) {
                $validator->errors()->add('id', "El empaque ya está {$packing->status}.");

                return;
            }

            if ($packing->created_by?->id !== $this->user()->id) {
                $validator->errors()->add('id', 'Solo quien creó el empaque puede finalizarlo.');

                return;
            }

            if ($error = $transitions->statusError($packing->dispatch_order, DispatchOrder::PACKING)) {
                $validator->errors()->add('id', $error);

                return;
            }

            if ($packing->packages()->doesntExist()) {
                $validator->errors()->add('id', 'La orden de empaque no tiene paquetes.');

                return;
            }

            if ($packing->packages()->where('status', PackingOrderPackage::OPEN)->exists()) {
                $validator->errors()->add('id', 'Hay paquetes abiertos: ciérrelos antes de finalizar.');

                return;
            }

            // Todas las referencias en empaque deben estar completas en los paquetes
            $pending = $service->pending($packing);

            if ($pending->isNotEmpty()) {
                $missing = $pending->map(fn ($item) => $item['product'].' ('.collect($item['sizes'])->map(fn ($size) => $size['size'].': '.$size['quantity'])->implode(', ').')')->implode(', ');
                $validator->errors()->add('id', "Faltan referencias por empacar: {$missing}.");
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
