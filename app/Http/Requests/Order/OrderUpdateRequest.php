<?php

namespace App\Http\Requests\Order;

use App\Models\Order;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class OrderUpdateRequest extends FormRequest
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
        $order = Order::find($this->route('id'));

        $user = $this->user();
        $has = fn (string $name): bool => $user->getDirectPermissions()->contains('name', $name);

        return app(PermissionService::class)->authorize($this->user(), $this->permissions())
            && (! $order || $has('orders.update') || ($has('orders.update.seller') && ! $this->exists('observation_managed') && $order->created_by?->id === $user->id) || ($has('orders.update.managed') && $order->status_seller === Order::APPROVED));
    }

    public function permissions(): array
    {
        return ['orders.update', 'orders.update.seller', 'orders.update.managed'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:orders,id'],
            'dispatch_type' => ['sometimes', 'required', 'string', 'in:'.implode(',', Order::dispatch_types())],
            'dispatch_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'observation_seller' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'observation_managed' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del pedido',
            'dispatch_type' => 'Tipo de despacho',
            'dispatch_date' => 'Fecha de despacho',
            'observation_seller' => 'Observación',
            'observation_managed' => 'Observación de cartera',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $order = Order::findOrFail($this->input('id'));

            // Cartera corrige su observación después de aprobar; lo demás del pedido ya no se cambia
            if ($this->exists('observation_managed')) {
                if ($order->status_seller !== Order::APPROVED || ! in_array($order->status_managed, [Order::APPROVED, Order::AUTHORIZED], true)) {
                    $validator->errors()->add('observation_managed', 'La observación de cartera se cambia cuando cartera ya aprobó el pedido.');
                } elseif ($this->hasAny(['dispatch_type', 'dispatch_date', 'observation_seller'])) {
                    $validator->errors()->add('id', 'De un pedido aprobado solo se cambia la observación de cartera.');
                } elseif (app(PartialUpdateService::class)->unchanged($order, $this->only(['observation_managed']))) {
                    $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
                }

                return;
            }

            if ($order->status_seller !== Order::PENDING) {
                $validator->errors()->add('id', 'Solo se puede editar un pedido pendiente.');

                return;
            }

            // Con despacho inmediato no hay fecha; con Antes o Después sí
            $type = $this->input('dispatch_type', $order->dispatch_type);
            $date = $this->exists('dispatch_date') ? $this->input('dispatch_date') : $order->dispatch_date?->format('Y-m-d');

            if ($type === Order::IMMEDIATE && $this->filled('dispatch_date')) {
                $validator->errors()->add('dispatch_date', 'Un despacho inmediato no lleva fecha.');

                return;
            }

            if ($type !== Order::IMMEDIATE && ! $date) {
                $validator->errors()->add('dispatch_date', 'Indica la fecha de despacho.');

                return;
            }

            $data = $this->only(['dispatch_type', 'dispatch_date', 'observation_seller']);

            if ($type === Order::IMMEDIATE && $order->dispatch_date) {
                $data['dispatch_date'] = null;
            }

            if (app(PartialUpdateService::class)->unchanged($order, $data)) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
