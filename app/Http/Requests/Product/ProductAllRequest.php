<?php

namespace App\Http\Requests\Product;

use App\Models\Product;
use App\Models\TechnicalSheet;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ProductAllRequest extends FormRequest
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
        return ['products.all', 'technical_sheets.production_orders.store', 'technical_sheets.production_orders.update', 'technical_sheets.transformations.store', 'management.production.save'];
    }

    public function rules(): array
    {
        $filters = [];

        foreach (array_keys(Product::filterable_columns()) as $key) {
            $filters['filters.'.$key] = ['nullable', 'array'];
            $filters['filters.'.$key.'.*'] = $key === 'technical_sheet_status'
                ? ['string', 'in:'.implode(',', [TechnicalSheet::PENDING, TechnicalSheet::REVIEW, TechnicalSheet::APPROVED, TechnicalSheet::CANCELLED])]
                : ['integer'];
        }

        return $filters + [
            'filters' => ['nullable', 'array:'.implode(',', array_keys(Product::filterable_columns()))],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'page' => ['nullable', 'numeric'],
            'search' => ['nullable', 'string', 'max:100'],
            'column' => ['nullable', 'string', 'in:'.implode(',', array_keys(Product::sortable_columns()))],
            'dir' => ['nullable', 'string', 'in:asc,desc'],
            'with_trashed' => ['required', 'boolean'],
            'original' => ['nullable', 'boolean'],
            'with_orders' => ['nullable', 'boolean'],
            'sheet_not_pending' => ['nullable', 'boolean'],
            'subcategory_id' => ['nullable', 'integer'],
            'group_id' => ['nullable', 'integer'],
            'include_product_id' => ['nullable', 'integer'],
        ];
    }

    public function attributes(): array
    {
        return [
            'filters' => 'Filtros',
            'filters.trademark' => 'Marca',
            'filters.trademark.*' => 'Marca',
            'filters.group' => 'Grupo',
            'filters.group.*' => 'Grupo',
            'filters.category' => 'Categoría',
            'filters.category.*' => 'Categoría',
            'filters.technical_sheet_collection' => 'Colección',
            'filters.technical_sheet_collection.*' => 'Colección',
            'filters.technical_sheet_garment_type' => 'Tipo de prenda',
            'filters.technical_sheet_garment_type.*' => 'Tipo de prenda',
            'filters.technical_sheet_wash_tone' => 'Tono de lavado',
            'filters.technical_sheet_wash_tone.*' => 'Tono de lavado',
            'filters.technical_sheet_boot_type' => 'Tipo de bota',
            'filters.technical_sheet_boot_type.*' => 'Tipo de bota',
            'filters.technical_sheet_status' => 'Estado de la ficha',
            'filters.technical_sheet_status.*' => 'Estado de la ficha',
            'per_page' => 'Registros por página.',
            'page' => 'N° de página.',
            'search' => 'Filtro de Busqueda.',
            'column' => 'Columna a ordenar.',
            'dir' => 'Sentido del orden.',
            'with_trashed' => 'Registros inactivos',
            'original' => 'Solo productos originales',
            'with_orders' => 'Solo con lotes',
            'sheet_not_pending' => 'Ficha que no esté pendiente',
            'subcategory_id' => 'Subcategoría',
            'group_id' => 'Grupo de la marca',
            'include_product_id' => 'Producto que siempre se incluye',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['with_trashed' => $this->boolean('with_trashed')]);

        // Por la URL llegan como texto ("true"), que la regla boolean no acepta
        foreach (['original', 'with_orders', 'sheet_not_pending'] as $filter) {
            if ($this->has($filter)) {
                $this->merge([$filter => $this->boolean($filter)]);
            }
        }
    }
}
