<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Subcategory;

class ProductSetService
{
    // Un producto es conjunto si la categoría de su subcategoría está marcada con settings.product_set
    public function isSet(mixed $subcategory_id): bool
    {
        if (blank($subcategory_id)) {
            return false;
        }

        return (bool) Subcategory::with(['category'])->find($subcategory_id)
            ?->category
            ->contains(fn ($category) => ! empty($category->settings?->product_set));
    }

    // Mensaje de error de las prendas de un conjunto, o null si están bien. $product_id: el conjunto que se edita
    public function error(mixed $subcategory_id, mixed $products, mixed $product_id = null): ?string
    {
        $products = collect(is_array($products) ? $products : [])->filter(fn ($id) => filled($id))->map(fn ($id) => (int) $id);

        if (! $this->isSet($subcategory_id)) {
            return $products->isEmpty() ? null : 'Solo un producto de una categoría de conjuntos lleva prendas asociadas.';
        }

        if ($products->count() < Product::MIN_SET_PRODUCTS || $products->count() > Product::MAX_SET_PRODUCTS) {
            return 'Un conjunto lleva mínimo '.Product::MIN_SET_PRODUCTS.' y máximo '.Product::MAX_SET_PRODUCTS.' prendas.';
        }

        if ($products->unique()->count() !== $products->count()) {
            return 'Las prendas del conjunto deben ser productos distintos.';
        }

        if (filled($product_id) && $products->contains((int) $product_id)) {
            return 'Un conjunto no puede ser prenda de sí mismo.';
        }

        $found = Product::with(['subcategory' => ['category']])->whereIn('id', $products)->get();

        if ($found->count() !== $products->count()) {
            return 'Alguna de las prendas no existe o está eliminada.';
        }

        if ($found->contains(fn ($product) => $this->isSet($product->subcategory_id))) {
            return 'Una prenda del conjunto no puede ser otro conjunto.';
        }

        return null;
    }
}
