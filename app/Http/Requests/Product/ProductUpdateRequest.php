<?php

namespace App\Http\Requests\Product;

use App\Models\Product;
use App\Models\Subcategory;
use App\Models\Subitem;
use App\Models\Trademark;
use App\Services\CatalogService;
use App\Services\LotLockService;
use App\Services\PartialUpdateService;
use App\Services\ReferenceFormatService;
use App\Services\PermissionService;
use App\Services\ProductSetService;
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
            'subcategory_id' => ['sometimes', 'required', 'exists:subitems,id,item_id,' . Subcategory::ITEM_ID],
            'products' => ['sometimes', 'array'],
            'products.*' => ['integer'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la linea',
            'name' => 'Nombre',
            'description' => 'Descripción',
            'products' => 'Prendas del conjunto',
            'products.*' => 'Prenda del conjunto',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $this->hasAny(['code', 'trademark_id', 'subcategory_id', 'products'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $product = Product::with(['products'])->find($this->route('id'));

            // La marca y la subcategoría que el producto ya tenía se aceptan aunque estén desactivadas; otra desactivada no
            app(CatalogService::class)->rejectDeactivated($validator, [
                'trademark_id' => [Trademark::class, $product->trademark_id],
                'subcategory_id' => [Subcategory::class, $product->subcategory_id],
            ]);

            $locked = [];
            foreach (['trademark_id' => 'la marca', 'subcategory_id' => 'la subcategoría', 'code' => 'la referencia'] as $field => $label) {
                if ($this->has($field)) {
                    $locked[$field] = [$label, $this->input($field), $product->{$field}];
                }
            }
            app(LotLockService::class)->rejectChanges($validator, $product, $locked);

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // El formato se exige solo si cambia la referencia o la marca; las antiguas del Siver que no cambian se conservan
            $code = $this->input('code', $product->code);
            $trademark_id = $this->input('trademark_id', $product->trademark_id);
            $code_changed = (string) $code !== (string) $product->code;

            if ($code_changed || (string) $trademark_id !== (string) $product->trademark_id) {
                $format_error = app(ReferenceFormatService::class)->error($trademark_id, $code);

                if ($format_error) {
                    $validator->errors()->add($code_changed ? 'code' : 'trademark_id', $format_error);

                    return;
                }
            }

            if (app(PartialUpdateService::class)->unchanged($product, $this->only(['code', 'trademark_id', 'subcategory_id', 'products']), ['products' => $product->products->pluck('id')->all()])) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');

                return;
            }

            // Las prendas se revisan si llegan o si cambia la subcategoría; un conjunto migrado sin prendas se deja editar
            if ($this->hasAny(['subcategory_id', 'products'])) {
                $set_error = app(ProductSetService::class)->error(
                    $this->input('subcategory_id', $product->subcategory_id),
                    $this->input('products', $this->has('subcategory_id') ? [] : $product->products->pluck('id')->all()),
                    $product->id
                );

                if ($set_error) {
                    $validator->errors()->add('products', $set_error);
                }
            }
        });
    }
    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);

        if (is_array($this->input('products'))) {
            $this->merge(['products' => array_map(fn ($id) => is_numeric($id) ? (int) $id : $id, $this->input('products'))]);
        }
    }
}
