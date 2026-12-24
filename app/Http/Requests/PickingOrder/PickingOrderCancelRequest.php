<?php

namespace App\Http\Requests\PickingOrder;

use App\Models\PickingOrder;
use App\Services\DispatchOrderTransitionService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PickingOrderCancelRequest extends FormRequest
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
        return ['picking_orders.cancel', 'picking_orders.lead'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'integer', 'exists:picking_orders,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la orden de alistamiento',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $picking = PickingOrder::with('dispatch_order')->findOrFail($this->input('id'));
            $has = fn (string $name): bool => $this->user()->getDirectPermissions()->contains('name', $name);

            if (! app(DispatchOrderTransitionService::class)->hasHeadquarter($this->user(), $picking->dispatch_order)) {
                $validator->errors()->add('id', 'No tienes acceso a la sede de esta orden.');

                return;
            }

            // Pendiente lo cancela quien lo creó; En revisión, el líder de bodega
            if ($picking->status === PickingOrder::PENDING) {
                if (! $has('picking_orders.cancel') || $picking->created_by?->id !== $this->user()->id) {
                    $validator->errors()->add('id', 'Solo quien creó el alistamiento puede cancelarlo mientras está Pendiente.');
                }
            } elseif ($picking->status === PickingOrder::REVIEWING) {
                if (! $has('picking_orders.lead')) {
                    $validator->errors()->add('id', 'El alistamiento está En revisión: solo el líder de bodega puede cancelarlo.');
                }
            } else {
                $validator->errors()->add('id', "El alistamiento ya está {$picking->status}.");
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
