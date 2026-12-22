<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Subcategory;
use App\Models\Trademark;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Un producto de una categoría de conjuntos (settings.product_set) se arma con 2 o 3 productos que ya existen.
 */
class ProductSetTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private int $trademark_id;

    private int $set_subcategory_id;

    private int $subcategory_id;

    private array $garments;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->makeUser(['products.store', 'products.update', 'products.find']), 'sanctum');

        $trademark = new Trademark;
        $trademark->name = 'ZTESTMARCA';
        $trademark->description = 'ZTESTMARCA';
        $trademark->settings = ['validations' => [['regex' => '/^ZT[0-9]{4}$/', 'message' => 'Debe iniciar con ZT y tener 4 números']]];
        $trademark->save();
        $this->trademark_id = $trademark->id;

        $this->set_subcategory_id = $this->subcategory('ZTESTCONJUNTOS', ['product_set' => true]);
        $this->subcategory_id = $this->subcategory('ZTESTPRENDAS', []);

        $this->garments = collect(['ZT0001', 'ZT0002', 'ZT0003', 'ZT0004'])->map(fn ($code) => Product::create([
            'code' => $code, 'trademark_id' => $this->trademark_id, 'subcategory_id' => $this->subcategory_id,
        ])->id)->all();
    }

    private function subcategory(string $name, array $settings): int
    {
        $category = new Category;
        $category->name = $name;
        $category->description = $name;
        $category->settings = $settings;
        $category->save();

        $subcategory = new Subcategory;
        $subcategory->name = $name;
        $subcategory->description = $name;
        $subcategory->settings = [];
        $subcategory->save();
        $subcategory->category()->attach($category->id);

        return $subcategory->id;
    }

    private function store(array $data)
    {
        return $this->postJson('/api/products/store', $data + ['code' => 'ZT0100', 'trademark_id' => $this->trademark_id, 'subcategory_id' => $this->set_subcategory_id]);
    }

    public function test_a_set_is_created_with_two_or_three_existing_products(): void
    {
        $id = $this->store(['products' => array_slice($this->garments, 0, 3)])->assertSuccessful()->json('data.product.id');

        $this->assertEqualsCanonicalizing(array_slice($this->garments, 0, 3), Product::find($id)->products->pluck('id')->all());
        $this->assertCount(3, $this->getJson('/api/products/find/'.$id)->assertSuccessful()->json('data.product.products'));
    }

    public function test_a_set_needs_between_two_and_three_distinct_products(): void
    {
        $this->store([])->assertStatus(422)->assertJsonValidationErrors(['products']);
        $this->store(['products' => [$this->garments[0]]])->assertStatus(422)->assertJsonValidationErrors(['products']);
        $this->store(['products' => $this->garments])->assertStatus(422)->assertJsonValidationErrors(['products']);
        $this->store(['products' => [$this->garments[0], $this->garments[0]]])->assertStatus(422)->assertJsonValidationErrors(['products']);
        $this->store(['products' => [$this->garments[0], 999999999]])->assertStatus(422)->assertJsonValidationErrors(['products']);
    }

    public function test_a_set_cannot_hold_another_set_and_other_products_cannot_hold_garments(): void
    {
        $set_id = $this->store(['products' => [$this->garments[0], $this->garments[1]]])->assertSuccessful()->json('data.product.id');

        $this->store(['code' => 'ZT0101', 'products' => [$set_id, $this->garments[2]]])->assertStatus(422)->assertJsonValidationErrors(['products']);
        $this->store(['code' => 'ZT0102', 'subcategory_id' => $this->subcategory_id, 'products' => [$this->garments[0], $this->garments[1]]])
            ->assertStatus(422)->assertJsonValidationErrors(['products']);
    }

    public function test_updating_a_set_changes_its_products_and_leaving_the_category_removes_them(): void
    {
        $id = $this->store(['products' => [$this->garments[0], $this->garments[1]]])->assertSuccessful()->json('data.product.id');

        $this->putJson('/api/products/update/'.$id, ['products' => [$this->garments[0], $id]])->assertStatus(422)->assertJsonValidationErrors(['products']);
        $this->putJson('/api/products/update/'.$id, ['products' => [$this->garments[1], $this->garments[0]]])->assertStatus(422)->assertJsonValidationErrors(['fields']);

        $this->putJson('/api/products/update/'.$id, ['products' => [$this->garments[2], $this->garments[3]]])->assertSuccessful();
        $this->assertEqualsCanonicalizing([$this->garments[2], $this->garments[3]], Product::find($id)->products->pluck('id')->all());

        $this->putJson('/api/products/update/'.$id, ['subcategory_id' => $this->subcategory_id])->assertSuccessful();
        $this->assertCount(0, Product::find($id)->products);
    }
}
