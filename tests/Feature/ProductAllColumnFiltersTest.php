<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\TechnicalSheet;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * El listado de productos se filtra por los valores de sus columnas (`filters[clave][]`): entre claves es «y» y entre los
 * valores de una clave, «o».
 */
class ProductAllColumnFiltersTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private array $products = [];

    private array $trademarks = [];

    private array $collections = [];

    private array $groups = [];

    private array $categories = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->makeUser(['products.all']), 'sanctum');

        foreach (['A' => TechnicalSheet::APPROVED, 'B' => TechnicalSheet::PENDING, 'C' => TechnicalSheet::APPROVED] as $letter => $status) {
            $group = $this->make('Group', ['name' => 'ZTEST GRUPO FILTRO '.$letter, 'description' => 'ZTEST']);
            $trademark = $this->make('Trademark', ['name' => 'ZTEST MARCA FILTRO '.$letter, 'description' => 'ZTEST', 'settings' => ['code' => 'Z'.$letter]]);
            $trademark->group()->sync([$group->id]);

            $category = $this->make('Category', ['name' => 'ZTEST CATEGORIA FILTRO '.$letter, 'description' => 'ZTEST']);
            $subcategory = $this->make('Subcategory', ['name' => 'ZTEST SUBCATEGORIA FILTRO '.$letter, 'description' => 'ZTEST']);
            $subcategory->category()->sync([$category->id]);

            $product = $this->make('Product', ['code' => 'ZTFL'.$letter.random_int(100, 999), 'trademark_id' => $trademark->id, 'subcategory_id' => $subcategory->id]);
            $collection_id = $this->catalog('Collection', 'ZTEST COLECCION FILTRO '.$letter);

            $this->make('TechnicalSheet', [
                'product_id' => $product->id,
                'collection_id' => $collection_id,
                'garment_type_id' => $this->catalog('GarmentType', 'ZTEST TIPO PRENDA FILTRO'),
                'wash_tone_id' => $this->catalog('WashTone', 'ZTEST TONO FILTRO'),
                'boot_type_id' => $this->catalog('BootType', 'ZTEST BOTA FILTRO'),
                'status' => $status,
            ]);

            $this->products[$letter] = $product->id;
            $this->trademarks[$letter] = $trademark->id;
            $this->collections[$letter] = $collection_id;
            $this->groups[$letter] = $group->id;
            $this->categories[$letter] = $category->id;
        }
    }

    private function listed(array $filters): array
    {
        $ids = $this->getJson('/api/products/all?'.http_build_query(['with_trashed' => 'false', 'search' => 'ZTFL', 'per_page' => 50, 'filters' => $filters]))
            ->assertStatus(200)
            ->json('data.products.*.id');

        sort($ids);

        return $ids;
    }

    private function expected(string ...$letters): array
    {
        $ids = array_map(fn ($letter) => $this->products[$letter], $letters);

        sort($ids);

        return $ids;
    }

    public function test_one_value_of_an_own_column(): void
    {
        $this->assertSame($this->expected('A'), $this->listed(['trademark' => [$this->trademarks['A']]]));
    }

    public function test_several_values_of_the_same_filter_are_added(): void
    {
        $this->assertSame($this->expected('A', 'C'), $this->listed(['trademark' => [$this->trademarks['A'], $this->trademarks['C']]]));
    }

    public function test_different_filters_are_combined(): void
    {
        $this->assertSame($this->expected('A', 'C'), $this->listed(['technical_sheet_status' => [TechnicalSheet::APPROVED]]));
        $this->assertSame($this->expected('C'), $this->listed(['technical_sheet_status' => [TechnicalSheet::APPROVED], 'technical_sheet_collection' => [$this->collections['B'], $this->collections['C']]]));
    }

    public function test_filters_through_several_relations(): void
    {
        $this->assertSame($this->expected('B'), $this->listed(['group' => [$this->groups['B']]]));
        $this->assertSame($this->expected('A', 'B'), $this->listed(['category' => [$this->categories['A'], $this->categories['B']]]));
    }

    public function test_every_declared_filter_runs(): void
    {
        foreach (array_keys(Product::filterable_columns()) as $key) {
            $this->listed([$key => [$key === 'technical_sheet_status' ? TechnicalSheet::REVIEW : 1]]);
        }

        $this->assertTrue(true);
    }

    public function test_an_unknown_filter_or_a_wrong_value_is_rejected(): void
    {
        $this->getJson('/api/products/all?with_trashed=false&filters[code][]=1')->assertStatus(422)->assertJsonValidationErrors(['filters']);
        $this->getJson('/api/products/all?with_trashed=false&filters[trademark][]=abc')->assertStatus(422)->assertJsonValidationErrors(['filters.trademark.0']);
        $this->getJson('/api/products/all?with_trashed=false&filters[technical_sheet_status][]=Otro')->assertStatus(422)->assertJsonValidationErrors(['filters.technical_sheet_status.0']);
    }
}
