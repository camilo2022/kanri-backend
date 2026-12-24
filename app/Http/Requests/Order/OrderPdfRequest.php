<?php

namespace App\Http\Requests\Order;

use Illuminate\Foundation\Http\FormRequest;

/** Ruta firmada: la firma de la URL es la autorización (como la orden de producción y la ficha técnica). */
class OrderPdfRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'integer', 'exists:orders,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del pedido',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
