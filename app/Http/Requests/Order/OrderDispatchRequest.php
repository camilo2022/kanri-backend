<?php

namespace App\Http\Requests\Order;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Services\CollectionService;
use App\Services\InvoiceService;
use App\Services\OrderDetailTransitionService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class OrderDispatchRequest extends FormRequest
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
            && (! $order || $has('orders.dispatch') || ($has('orders.dispatch.seller') && $order->created_by?->id === $user->id) || ($has('orders.dispatch.managed') && $order->status_seller === Order::APPROVED));
    }

    public function permissions(): array
    {
        return ['orders.dispatch', 'orders.dispatch.seller', 'orders.dispatch.managed'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:orders,id'],
            'details' => ['nullable', 'array', 'min:1'],
            'details.*' => ['integer', 'distinct'],
            'invoices' => ['required', 'array', 'min:1'],
            'invoices.*.system' => ['required', 'string', 'in:'.implode(',', InvoiceService::SYSTEMS)],
            'invoices.*.number' => ['required', 'string', 'max:20', 'distinct', 'regex:/^[A-Za-z]+[-\s]?\d+$/'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del pedido',
            'details' => 'Referencias',
            'details.*' => 'Referencia',
            'invoices' => 'Facturas',
            'invoices.*.system' => 'Sistema de la factura',
            'invoices.*.number' => 'Número de la factura',
        ];
    }

    public function messages(): array
    {
        return [
            'invoices.*.number.regex' => 'El número de la factura debe ser el prefijo seguido del número, tal cual aparece en el sistema (ej. FBE10).',
            'invoices.*.number.distinct' => 'No puedes repetir una factura.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (! app(CollectionService::class)->current()) {
                $validator->errors()->add('id', 'No hay una colección vigente para la fecha de hoy.');

                return;
            }

            $order = Order::findOrFail($this->input('id'));

            // Sin `details` se despachan todas las referencias aprobadas; con `details`, solo esas
            $details = $order->details()
                ->when($this->filled('details'), fn ($query) => $query->whereIn('id', $this->input('details')), fn ($query) => $query->where('status', OrderDetail::APPROVED))
                ->get();

            if ($this->filled('details') && $details->count() !== count($this->input('details'))) {
                $validator->errors()->add('details', 'Todas las referencias deben ser de este pedido.');

                return;
            }

            if ($details->isEmpty()) {
                $validator->errors()->add('id', 'El pedido no tiene referencias para despachar.');

                return;
            }

            foreach ($details as $detail) {
                // Una referencia comprometida ya está en una orden de despacho de bodega
                $error = $detail->status === OrderDetail::COMMITTED
                    ? 'Una referencia comprometida la despacha bodega con su orden de despacho.'
                    : app(OrderDetailTransitionService::class)->check($detail, OrderDetail::DISPATCHED);

                if ($error) {
                    $validator->errors()->add('id', $error);

                    return;
                }
            }

            // Todas las facturas deben existir en su sistema; las guarda el controlador en la orden de despacho
            $service = app(InvoiceService::class);
            $registered = [];

            foreach ($this->input('invoices') as $index => $invoice) {
                $parsed = $service->parse($invoice['number']);
                $result = $service->verify($invoice['system'], $parsed['prefix'], $parsed['number'], $order->headquarter);

                if (! $result['verified']) {
                    $validator->errors()->add("invoices.{$index}.number", $result['exists'] === false
                        ? "La factura {$invoice['number']} no existe en ".($invoice['system'] === InvoiceService::SIESA ? 'Siesa' : 'Visual TNS').'.'
                        : "No se pudo verificar la factura {$invoice['number']}: {$result['message']}");

                    continue;
                }

                $registered[] = [
                    'system' => $invoice['system'],
                    'prefix' => $parsed['prefix'],
                    'number' => $parsed['number'],
                    'verified' => true,
                    'message' => $result['message'],
                ];
            }

            $this->merge(['registered' => $registered]);
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
