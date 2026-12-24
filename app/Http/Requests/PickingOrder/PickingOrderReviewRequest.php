<?php

namespace App\Http\Requests\PickingOrder;

use App\Models\PickingOrder;
use App\Services\DispatchOrderTransitionService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PickingOrderReviewRequest extends FormRequest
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
        return ['picking_orders.review'];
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

            if (! app(DispatchOrderTransitionService::class)->hasHeadquarter($this->user(), $picking->dispatch_order)) {
                $validator->errors()->add('id', 'No tienes acceso a la sede de esta orden.');

                return;
            }

            if ($picking->status !== PickingOrder::PENDING) {
                $validator->errors()->add('id', "El alistamiento está {$picking->status}; no se manda a revisión.");

                return;
            }

            if ($picking->created_by?->id !== $this->user()->id) {
                $validator->errors()->add('id', 'Solo quien creó el alistamiento puede mandarlo a revisión.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
