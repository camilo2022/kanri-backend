<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\TechnicalSheet;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Con lotes (no cancelados) el producto no cambia de marca, subcategoría ni referencia, ni la ficha de tipo de prenda; sin lotes
 * o con solo lotes cancelados sí. Enviar el mismo valor no es un cambio.
 */
class LotLockTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private function sheet(): array
    {
        $trademark = $this->make('Trademark', ['name' => 'ZTEST MARCA', 'description' => 'ZTEST']);
        $other_trademark = $this->make('Trademark', ['name' => 'ZTEST MARCA DOS', 'description' => 'ZTEST', 'settings' => ['validations' => [['id' => 1, 'regex' => '/^ZT-[0-9]{3}$/', 'message' => 'Debe iniciar con ZT-', 'created_at' => now()->toDateString(), 'updated_at' => null, 'deleted_at' => null]]]]);
        $subcategory = $this->make('Subcategory', ['name' => 'ZTEST SUBCATEGORIA', 'description' => 'ZTEST']);
        $classic = $this->make('GarmentType', ['name' => 'ZTEST CLASICO', 'description' => 'ZTEST']);
        $fashion = $this->make('GarmentType', ['name' => 'ZTEST MODA', 'description' => 'ZTEST']);

        $product = new Product;
        $product->forceFill(['code' => 'ZT-001', 'subcategory_id' => $subcategory->id, 'trademark_id' => $trademark->id])->save();

        Schema::disableForeignKeyConstraints();
        $sheet = new TechnicalSheet;
        $sheet->forceFill(['code' => 'ZTEST-1', 'consecutive' => 1, 'date' => now()->toDateString(), 'status' => TechnicalSheet::PENDING, 'physical_sample' => false, 'number_of_buttons' => 0, 'measure_of_waistband' => 1, 'product_id' => $product->id, 'garment_type_id' => $classic->id]
            + array_fill_keys(['collection_id', 'subgroup_id', 'wash_tone_id', 'color_id', 'waistband_type_id', 'boot_type_id', 'yoke_type_id', 'back_type_id', 'pattern_maker_id'], 1))->save();
        Schema::enableForeignKeyConstraints();

        return [$product, $sheet, compact('other_trademark', 'fashion')];
    }

    private function lot(TechnicalSheet $sheet, string $status): void
    {
        Schema::disableForeignKeyConstraints();
        $order = new ProductionOrder;
        $order->forceFill(['consecutive' => 'ZT'.random_int(1000, 9999), 'cut' => 'A', 'technical_sheet_id' => $sheet->id, 'uuid' => (string) \Illuminate\Support\Str::uuid(), 'status' => $status])->save();
        Schema::enableForeignKeyConstraints();
    }

    public function test_the_product_and_the_sheet_keep_their_data_while_they_have_lots(): void
    {
        $this->actingAs($this->makeUser(['products.update', 'technical_sheets.update']), 'sanctum');
        [$product, $sheet, $other] = $this->sheet();
        $this->lot($sheet, ProductionOrder::APPROVED);

        $this->putJson('/api/products/update/'.$product->id, ['trademark_id' => $other['other_trademark']->id])
            ->assertStatus(422)->assertJsonValidationErrors(['trademark_id']);
        $this->assertSame($product->trademark_id, $product->fresh()->trademark_id);

        $this->putJson('/api/technical_sheets/update/'.$sheet->id, ['garment_type_id' => $other['fashion']->id])
            ->assertStatus(422)->assertJsonValidationErrors(['garment_type_id']);
        $this->assertSame($sheet->garment_type_id, $sheet->fresh()->garment_type_id);

        $this->putJson('/api/technical_sheets/update/'.$sheet->id, ['garment_type_id' => $sheet->garment_type_id])
            ->assertJsonMissingValidationErrors(['garment_type_id']);
    }

    public function test_without_lots_or_with_only_cancelled_ones_they_can_change(): void
    {
        $this->actingAs($this->makeUser(['products.update', 'technical_sheets.update']), 'sanctum');
        [$product, $sheet, $other] = $this->sheet();

        $this->putJson('/api/technical_sheets/update/'.$sheet->id, ['garment_type_id' => $other['fashion']->id])
            ->assertJsonMissingValidationErrors(['garment_type_id']);

        $this->lot($sheet, ProductionOrder::CANCELLED);

        $this->putJson('/api/products/update/'.$product->id, ['trademark_id' => $other['other_trademark']->id])->assertSuccessful();
        $this->assertSame($other['other_trademark']->id, $product->fresh()->trademark_id);
    }

    public function test_a_sheet_does_not_move_to_another_product(): void
    {
        $this->actingAs($this->makeUser(['technical_sheets.update']), 'sanctum');
        [$product, $sheet] = $this->sheet();

        $other = new Product;
        $other->forceFill(['code' => 'ZT-002', 'subcategory_id' => $product->subcategory_id, 'trademark_id' => $product->trademark_id])->save();

        $this->putJson('/api/technical_sheets/update/'.$sheet->id, ['product_id' => $other->id])
            ->assertStatus(422)->assertJsonPath('errors.product_id.0', 'No se puede cambiar el producto de una ficha técnica.');
        $this->assertSame($product->id, $sheet->fresh()->product_id);

        $this->putJson('/api/technical_sheets/update/'.$sheet->id, ['product_id' => $product->id, 'observation' => 'ZTEST'])
            ->assertJsonMissingValidationErrors(['product_id']);
    }
}
