<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Subcategory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Al desactivar una categoría se desactivan en cadena sus subcategorías activas, cada una con su historial.
 */
class CategoryDeleteCascadeTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    public function test_deleting_a_category_deactivates_its_active_subcategories(): void
    {
        $this->actingAs($this->makeUser([
            'categorization.categories.store',
            'categorization.categories.delete',
            'categorization.categories.subcategories.store',
        ]), 'sanctum');

        $category_id = $this->postJson('/api/categorization/categories/store', [
            'name' => 'ZTESTCATEGORIA', 'description' => 'ZTESTCATEGORIA',
        ])->assertSuccessful()->json('data.category.id');

        $subcategory_id = $this->postJson('/api/categorization/categories/subcategories/store', [
            'category_id' => $category_id, 'name' => 'ZTESTSUBCATEGORIA', 'description' => 'ZTESTSUBCATEGORIA',
        ])->assertSuccessful()->json('data.subcategory.id');

        $this->deleteJson('/api/categorization/categories/delete/'.$category_id)->assertSuccessful();

        $this->assertNull(Subcategory::find($subcategory_id));
        $this->assertNotNull(Subcategory::withTrashed()->find($subcategory_id)->deleted_at);
        $this->assertNotNull(Category::withTrashed()->find($category_id)->deleted_at);
    }
}
