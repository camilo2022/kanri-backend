<?php

namespace App\Http\Requests\PackingOrder;

use App\Models\PackingOrder;
use App\Services\DispatchOrderTransitionService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PackingOrderFindRequest extends FormRequest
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
        return ['packing_orders.find'];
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

            // Un empaque pendiente solo lo ve quien lo creó
            if ($packing->status === PackingOrder::PENDING && $packing->created_by?->id !== $this->user()->id) {
                $validator->errors()->add('id', 'Solo quien creó el empaque puede consultarlo mientras está Pendiente.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
