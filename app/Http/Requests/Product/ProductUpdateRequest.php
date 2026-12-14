<?php

namespace App\Http\Requests\Product;

use App\Models\Product;
use App\Models\Subcategory;
use App\Models\Subitem;
use App\Models\Trademark;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ProductUpdateRequest extends FormRequest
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
        return ['products.update'];
    }

    public function rules(): array
    {
        $trademark = Subitem::find($this->trademark_id);

        return [
            'id' => ['required', 'exists:products,id'],
            'code' => ['sometimes', 'required', 'string', 'no_html', 'max:20', 'unique:products,code,' . $this->route('id') . ',id'],
            'trademark_id' => ['sometimes', 'required', 'exists:subitems,id,item_id,' . Trademark::ITEM_ID],
            'subcategory_id' => ['sometimes', 'required', 'exists:subitems,id,item_id,' . Subcategory::ITEM_ID]
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la linea',
            'name' => 'Nombre',
            'description' => 'Descripción'
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $this->hasAny(['code', 'trademark_id', 'subcategory_id'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (app(PartialUpdateService::class)->unchanged(Product::find($this->route('id')), $this->only(['code', 'trademark_id', 'subcategory_id']))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }
    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
