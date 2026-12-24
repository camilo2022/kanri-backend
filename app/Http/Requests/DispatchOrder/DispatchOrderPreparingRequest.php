<?php

namespace App\Http\Requests\DispatchOrder;

use App\Models\DispatchOrder;
use App\Models\DispatchOrderDetail;
use App\Models\PickingOrder;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class DispatchOrderPreparingRequest extends FormRequest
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
        return ['dispatch_orders.preparing'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'integer', 'exists:dispatch_orders,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la orden de despacho',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $order = DispatchOrder::findOrFail($this->input('id'));

            if (! $this->user()?->employee?->headquarters()->whereKey($order->headquarter_id)->exists()) {
                $validator->errors()->add('id', 'No tienes acceso a la sede de esta orden.');

                return;
            }

            if ($order->status !== DispatchOrder::PICKING) {
                $validator->errors()->add('id', 'La orden de despacho no está '.DispatchOrder::PICKING." (está {$order->status}).");

                return;
            }

            // No se devuelve a Preparando con un alistamiento en curso, en revisión o aprobado (el cancelado no cuenta)
            $picking = $order->picking_order;

            if ($picking) {
                $validator->errors()->add('id', $picking->status === PickingOrder::APPROVED
                    ? 'El alistamiento ya está aprobado; la orden no se devuelve a Preparando.'
                    : "Hay un alistamiento {$picking->status}: cancélelo antes de devolver la orden a Preparando.");

                return;
            }

            if ($order->details()->where('status', DispatchOrderDetail::PICKED)->doesntExist()) {
                $validator->errors()->add('id', 'La orden no tiene referencias alistadas.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
