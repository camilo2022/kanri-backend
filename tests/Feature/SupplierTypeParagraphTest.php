<?php

namespace Tests\Feature;

use App\Models\SupplierType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * El apartado del tipo de proveedor solo se exige cuando aplica a la orden de producción; sus errores salen en settings.paragraph.
 */
class SupplierTypeParagraphTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private function body(string $name, array $settings): array
    {
        return ['name' => $name, 'description' => $name, 'settings' => $settings + ['has_person' => false, 'has_account_bank' => false]];
    }

    public function test_a_supplier_type_without_production_order_is_created_without_paragraph(): void
    {
        $this->actingAs($this->makeUser(['supplier_types.store']), 'sanctum');

        $this->postJson('/api/typification/supplier_types/store', $this->body('ZTEST PROVEEDOR UNO', ['in_production_order' => false]))->assertSuccessful();
    }

    public function test_the_paragraph_is_required_in_settings_when_it_applies_to_the_production_order(): void
    {
        $this->actingAs($this->makeUser(['supplier_types.store']), 'sanctum');

        $this->postJson('/api/typification/supplier_types/store', $this->body('ZTEST PROVEEDOR DOS', ['in_production_order' => true]))
            ->assertStatus(422)->assertJsonValidationErrors(['settings.paragraph']);
    }

    public function test_a_repeated_paragraph_is_reported_in_settings_paragraph(): void
    {
        $this->actingAs($this->makeUser(['supplier_types.store']), 'sanctum');
        $this->make('SupplierType', ['name' => 'ZTEST PROVEEDOR TRES', 'description' => 'ZTEST PROVEEDOR TRES', 'settings' => ['has_person' => false, 'has_account_bank' => false, 'in_production_order' => true, 'paragraph' => 'production']]);

        $this->postJson('/api/typification/supplier_types/store', $this->body('ZTEST PROVEEDOR CUATRO', ['in_production_order' => true, 'paragraph' => 'production']))
            ->assertStatus(422)->assertJsonValidationErrors(['settings.paragraph']);
    }

    public function test_the_paragraph_is_not_saved_when_it_does_not_belong_to_the_production_order(): void
    {
        $this->actingAs($this->makeUser(['supplier_types.store']), 'sanctum');

        $id = $this->postJson('/api/typification/supplier_types/store', $this->body('ZTEST PROVEEDOR CINCO', ['in_production_order' => false, 'paragraph' => 'production']))
            ->assertSuccessful()->json('data.supplier_type.id');

        $this->assertObjectNotHasProperty('paragraph', SupplierType::find($id)->settings);
    }
}
