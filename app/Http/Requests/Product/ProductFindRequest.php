<?php

namespace App\Http\Requests\Product;

use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ProductFindRequest extends FormRequest
{
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Error de validación.',
            'attributes' => $this->attributes(),
            'errors' => $validator->errors()
        ], 422));
    }

    public function authorize(): bool
    {
        return app(PermissionService::class)->authorize($this->user(), $this->permissions());
    }

    public function permissions(): array
    {
        return ['products.find', 'technical_sheets.store', 'technical_sheets.update', 'technical_sheets.transformations.store', 'technical_sheets.transformations.update', 'technical_sheets.production_orders.store', 'technical_sheets.production_orders.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:products,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del producto'
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
