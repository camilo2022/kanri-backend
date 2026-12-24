<?php

namespace App\Http\Requests\DispatchOrder;

use App\Models\DispatchOrder;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class DispatchOrderFindRequest extends FormRequest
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
        return ['dispatch_orders.find'];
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
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
