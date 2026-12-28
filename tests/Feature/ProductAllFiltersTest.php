<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Los filtros de sí o no del listado de productos llegan por la URL como texto ("true"): se convierten antes de validar.
 */
class ProductAllFiltersTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    public function test_the_yes_or_no_filters_arrive_as_text_in_the_url(): void
    {
        $this->actingAs($this->makeUser(['products.all']), 'sanctum');

        $this->getJson('/api/products/all?with_trashed=false&original=true&with_orders=true&sheet_not_pending=true&per_page=5')->assertStatus(200);
        $this->getJson('/api/products/all?with_trashed=false&original=false&with_orders=0&per_page=5')->assertStatus(200);
        $this->getJson('/api/products/all?with_trashed=false&per_page=5')->assertStatus(200);
    }

    public function test_only_codes_returns_every_product_with_its_id_and_code(): void
    {
        $this->actingAs($this->makeUser(['products.all']), 'sanctum');

        $products = $this->getJson('/api/products/all?with_trashed=false&only_codes=true')->assertStatus(200)->json('data.products');

        $this->assertCount(Product::count(), $products);
        $this->assertSame([], array_filter($products, fn ($product) => array_keys($product) !== ['id', 'code']));
    }
}
