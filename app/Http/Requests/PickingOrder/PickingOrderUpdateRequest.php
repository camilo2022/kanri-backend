<?php

namespace App\Http\Requests\PickingOrder;

use App\Models\PickingOrder;
use App\Services\DispatchOrderTransitionService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PickingOrderUpdateRequest extends FormRequest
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
        return ['picking_orders.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'integer', 'exists:picking_orders,id'],
            'details' => ['required', 'array', 'min:1'],
            'details.*.picking_order_detail_id' => ['required', 'integer', 'distinct', 'exists:picking_order_details,id'],
            'details.*.quantities' => ['required', 'array', 'min:1'],
            'details.*.quantities.*.size_id' => ['required', 'integer', 'exists:subitems,id'],
            'details.*.quantities.*.quantity' => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la orden de alistamiento',
            'details' => 'Referencias',
            'details.*.picking_order_detail_id' => 'Referencia del alistamiento',
            'details.*.quantities' => 'Tallas',
            'details.*.quantities.*.size_id' => 'Talla',
            'details.*.quantities.*.quantity' => 'Cantidad alistada',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $picking = PickingOrder::with(['dispatch_order', 'details' => ['quantities']])->findOrFail($this->input('id'));

            if (! app(DispatchOrderTransitionService::class)->hasHeadquarter($this->user(), $picking->dispatch_order)) {
                $validator->errors()->add('id', 'No tienes acceso a la sede de esta orden.');

                return;
            }

            if ($picking->status !== PickingOrder::PENDING) {
                $validator->errors()->add('id', $picking->status === PickingOrder::REVIEWING
                    ? 'El alistamiento está En revisión: solo el líder de bodega puede modificarlo.'
                    : "El alistamiento ya está {$picking->status}.");

                return;
            }

            if ($picking->created_by?->id !== $this->user()->id) {
                $validator->errors()->add('id', 'Solo quien creó el alistamiento puede registrar el conteo.');

                return;
            }

            foreach ($this->input('details') as $index => $item) {
                $detail = $picking->details->firstWhere('id', (int) $item['picking_order_detail_id']);

                if (! $detail) {
                    $validator->errors()->add("details.{$index}.picking_order_detail_id", 'La referencia no es de este alistamiento.');

                    continue;
                }

                $sizes = collect($item['quantities'])->pluck('size_id')->map(fn ($id) => (int) $id);

                if ($sizes->unique()->count() !== $sizes->count()) {
                    $validator->errors()->add("details.{$index}.quantities", 'Una talla se repite en la referencia.');

                    continue;
                }

                // Se cuenta sobre las tallas filtradas (se puede contar de más, no agregar tallas)
                if ($sizes->diff($detail->quantities->pluck('size_id'))->isNotEmpty()) {
                    $validator->errors()->add("details.{$index}.quantities", 'La talla no es de la referencia alistada.');
                }
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
