<?php

namespace App\Http\Requests\DispatchOrder;

use App\Models\Carrier;
use App\Models\DispatchOrder;
use App\Services\InvoiceService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class DispatchOrderUpdateRequest extends FormRequest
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
        return ['dispatch_orders.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'integer', 'exists:dispatch_orders,id'],
            'invoices' => ['required', 'array', 'min:1'],
            'invoices.*.system' => ['required', 'string', 'in:'.implode(',', InvoiceService::SYSTEMS)],
            'invoices.*.number' => ['required', 'string', 'max:20', 'distinct', 'regex:/^[A-Za-z]+[-\s]?\d+$/'],
            'carrier_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.Carrier::ITEM_ID.',deleted_at,NULL'],
            'guide' => ['required', 'string', 'max:50'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la orden de despacho',
            'invoices' => 'Facturas',
            'invoices.*.system' => 'Sistema de la factura',
            'invoices.*.number' => 'Número de la factura',
            'carrier_id' => 'Transportadora',
            'guide' => 'Guía',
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

            $order = DispatchOrder::findOrFail($this->input('id'));

            if (! $this->user()?->employee?->headquarters()->whereKey($order->headquarter_id)->exists()) {
                $validator->errors()->add('id', 'No tienes acceso a la sede de esta orden.');

                return;
            }

            // Las facturas, la transportadora y la guía se registran cuando la orden está facturando
            if ($order->status !== DispatchOrder::INVOICING) {
                $validator->errors()->add('id', 'La orden de despacho no está '.DispatchOrder::INVOICING." (está {$order->status}).");

                return;
            }

            // Cada factura se verifica en su sistema: si dice que no existe no se guarda nada; si no se pudo consultar queda sin verificar
            $service = app(InvoiceService::class);
            $registered = [];

            foreach ($this->input('invoices') as $index => $invoice) {
                $parsed = $service->parse($invoice['number']);

                if (! $parsed) {
                    $validator->errors()->add("invoices.{$index}.number", 'El número de la factura debe ser el prefijo seguido del número (ej. FBE10).');

                    continue;
                }

                $result = $service->verify($invoice['system'], $parsed['prefix'], $parsed['number'], $order->headquarter);

                if ($result['exists'] === false) {
                    $validator->errors()->add("invoices.{$index}.number", "La factura {$invoice['number']} no existe en ".($invoice['system'] === InvoiceService::SIESA ? 'Siesa' : 'Visual TNS').'.');

                    continue;
                }

                $registered[] = [
                    'system' => $invoice['system'],
                    'prefix' => $parsed['prefix'],
                    'number' => $parsed['number'],
                    'verified' => $result['verified'],
                    'message' => $result['message'],
                ];
            }

            // El controlador guarda las facturas ya verificadas
            $this->merge(['registered' => $registered]);
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
