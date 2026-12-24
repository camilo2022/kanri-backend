<?php

namespace App\Http\Requests\DispatchOrder;

use Illuminate\Foundation\Http\FormRequest;

/** Ruta firmada: la firma de la URL es la autorización (como la orden de producción y la ficha técnica). */
class DispatchOrderPdfRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'uuid' => ['required', 'uuid', 'exists:dispatch_orders,uuid'],
        ];
    }

    public function attributes(): array
    {
        return [
            'uuid' => 'Código de la orden de despacho',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['uuid' => $this->route('uuid')]);
    }
}
