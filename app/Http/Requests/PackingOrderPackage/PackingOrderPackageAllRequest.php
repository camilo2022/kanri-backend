<?php

namespace App\Http\Requests\PackingOrderPackage;

use App\Models\PackingOrder;
use App\Models\PackingOrderPackage;
use App\Services\DispatchOrderTransitionService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PackingOrderPackageAllRequest extends FormRequest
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
        return ['packing_orders.packages.all'];
    }

    public function rules(): array
    {
        return [
            'packing_order_id' => ['required', 'integer', 'exists:packing_orders,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'packing_order_id' => 'Orden de empaque',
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
            }
        });
    }
}
