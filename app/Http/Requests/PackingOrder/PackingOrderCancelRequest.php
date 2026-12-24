<?php

namespace App\Http\Requests\PackingOrder;

use App\Models\PackingOrder;
use App\Services\DispatchOrderTransitionService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PackingOrderCancelRequest extends FormRequest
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
        return ['packing_orders.cancel'];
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

            $packing = PackingOrder::with('dispatch_order')->findOrFail($this->input('id'));

            if (! app(DispatchOrderTransitionService::class)->hasHeadquarter($this->user(), $packing->dispatch_order)) {
                $validator->errors()->add('id', 'No tienes acceso a la sede de esta orden.');

                return;
            }

            if ($packing->status !== PackingOrder::PENDING) {
                $validator->errors()->add('id', "El empaque ya está {$packing->status}.");

                return;
            }

            if ($packing->created_by?->id !== $this->user()->id) {
                $validator->errors()->add('id', 'Solo quien creó el empaque puede cancelarlo.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
