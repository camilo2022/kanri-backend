<?php

namespace App\Http\Requests\PackingOrder;

use Illuminate\Foundation\Http\FormRequest;

/** Ruta firmada: la firma de la URL es la autorización (como la orden de producción y la ficha técnica). */
class PackingOrderPdfRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'uuid' => ['required', 'uuid', 'exists:packing_orders,uuid'],
        ];
    }

    public function attributes(): array
    {
        return [
            'uuid' => 'Código de la orden de empaque',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['uuid' => $this->route('uuid')]);
    }
}
