<?php

namespace Tests\Feature;

use App\Models\Operation;
use App\Models\Process;
use App\Models\Product;
use App\Models\TechnicalSheet;
use App\Services\TechnicalSheetContentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * La ficha solo lleva insumos y procesos que son lo que dicen ser; uno desactivado se acepta si la ficha ya lo tenía. El
 * producto no recibe una marca o subcategoría desactivada, salvo la que ya tenía.
 */
class TechnicalSheetContentTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    public function test_the_sheet_only_takes_real_supplies_and_processes_and_keeps_its_deactivated_ones(): void
    {
        config(['audit.console' => true]);

        $service = app(TechnicalSheetContentService::class);
        $process = $this->make('Process', ['name' => 'ZTEST PROCESO', 'description' => 'ZTEST']);
        $kept_process = $this->make('Process', ['name' => 'ZTEST PROCESO VIEJO', 'description' => 'ZTEST VIEJO']);
        $gone_process = $this->make('Process', ['name' => 'ZTEST PROCESO OTRO', 'description' => 'ZTEST OTRO']);
        $supply = $this->make('Supply', ['name' => 'ZTEST INSUMO', 'description' => 'ZTEST', 'settings' => ['values' => []]]);
        $kept_supply = $this->make('Supply', ['name' => 'ZTEST INSUMO VIEJO', 'description' => 'ZTEST', 'settings' => ['values' => []]]);
        $gone_supply = $this->make('Supply', ['name' => 'ZTEST INSUMO OTRO', 'description' => 'ZTEST', 'settings' => ['values' => []]]);

        Schema::disableForeignKeyConstraints();
        $sheet = new TechnicalSheet;
        $sheet->forceFill(['code' => 'ZTEST-C', 'consecutive' => 987657, 'date' => now()->toDateString(), 'status' => TechnicalSheet::PENDING, 'physical_sample' => false, 'number_of_buttons' => 0, 'measure_of_waistband' => 1, 'product_id' => 987657]
            + array_fill_keys(['collection_id', 'garment_type_id', 'subgroup_id', 'wash_tone_id', 'color_id', 'waistband_type_id', 'boot_type_id', 'yoke_type_id', 'back_type_id', 'pattern_maker_id'], 1))->save();
        Schema::enableForeignKeyConstraints();

        $this->make('TechnicalSheetDetail', ['technical_sheet_id' => $sheet->id, 'model_type' => Process::class, 'model_id' => $kept_process->id, 'status' => 'Pendiente']);
        $sheet->supplies()->attach($kept_supply->id);

        foreach ([$kept_process, $gone_process, $kept_supply, $gone_supply] as $deactivated) {
            $deactivated->delete();
        }

        $detail = fn ($type, $id) => ['model_type' => $type, 'model_id' => $id, 'status' => 'Pendiente'];

        $this->assertSame([], $service->errors([$detail(Process::class, $process->id), $detail(Process::class, $kept_process->id)], [$supply->id, $kept_supply->id], $sheet));

        $errors = $service->errors(
            [$detail(Process::class, $gone_process->id), $detail(Operation::class, $process->id), $detail('App\Models\User', 1), $detail(Process::class, $kept_process->id)],
            [$gone_supply->id, $process->id, 'x'],
            $sheet
        );

        $this->assertSame(['technical_sheet_details.0.model_id', 'technical_sheet_details.1.model_id', 'technical_sheet_details.2.model_type', 'supplies.0', 'supplies.1', 'supplies.2'], array_keys($errors));

        $this->assertArrayHasKey('technical_sheet.supplies.0', $service->errors([], [$kept_supply->id], null, 'technical_sheet.'), 'sin ficha, un desactivado no entra');
    }

    public function test_a_product_does_not_take_a_deactivated_trademark_unless_it_already_had_it(): void
    {
        $this->actingAs($this->makeUser(['products.store', 'products.update']), 'sanctum');
        $rule = [['id' => 1, 'regex' => '/^ZT/', 'message' => 'Debe iniciar con ZT', 'created_at' => now()->toDateString(), 'updated_at' => null, 'deleted_at' => null]];
        $own = $this->make('Trademark', ['name' => 'ZTEST MARCA PROPIA', 'description' => 'ZTEST A', 'settings' => ['validations' => $rule]]);
        $other = $this->make('Trademark', ['name' => 'ZTEST MARCA OTRA', 'description' => 'ZTEST B', 'settings' => ['validations' => $rule]]);
        $subcategory = $this->make('Subcategory', ['name' => 'ZTEST SUBCATEGORIA', 'description' => 'ZTEST']);
        $new_subcategory = $this->make('Subcategory', ['name' => 'ZTEST SUBCATEGORIA DOS', 'description' => 'ZTEST DOS']);

        $product = new Product;
        $product->forceFill(['code' => 'ZTC1', 'subcategory_id' => $subcategory->id, 'trademark_id' => $own->id])->save();

        $own->delete();
        $other->delete();

        $this->postJson('/api/products/store', ['code' => 'ZTC2', 'trademark_id' => $other->id, 'subcategory_id' => $subcategory->id])
            ->assertStatus(422)->assertJsonValidationErrors(['trademark_id']);
        $this->putJson('/api/products/update/'.$product->id, ['trademark_id' => $other->id])
            ->assertStatus(422)->assertJsonValidationErrors(['trademark_id']);
        $this->putJson('/api/products/update/'.$product->id, ['trademark_id' => $own->id, 'subcategory_id' => $new_subcategory->id])->assertSuccessful();
        $this->assertSame($new_subcategory->id, $product->fresh()->subcategory_id);
    }

    public function test_a_transformation_takes_one_supply_per_supply_type(): void
    {
        $this->actingAs($this->makeUser(['technical_sheets.transformations.store']), 'sanctum');
        $type = $this->make('SupplyType', ['name' => 'ZTEST TIPO', 'description' => 'ZTEST', 'settings' => ['in_technical_sheet' => false]]);
        $other_type = $this->make('SupplyType', ['name' => 'ZTEST TIPO DOS', 'description' => 'ZTEST DOS', 'settings' => ['in_technical_sheet' => false]]);
        $supplies = collect(['UNO' => $type, 'DOS' => $type, 'TRES' => $other_type])->map(function ($supply_type, $name) {
            $supply = $this->make('Supply', ['name' => 'ZTEST INSUMO '.$name, 'description' => 'ZTEST '.$name, 'settings' => ['values' => []]]);
            $supply->supply_type()->attach($supply_type->id);

            return $supply->id;
        });

        $send = fn (array $ids) => $this->postJson('/api/technical_sheets/transformations/store', ['technical_sheet' => ['supplies' => $ids]])->assertStatus(422);

        $send([$supplies['UNO'], $supplies['TRES'], $supplies['DOS']])
            ->assertJsonValidationErrors(['supply.'.$type->id => 'Solo se permite un insumo por tipo de insumo.'])
            ->assertJsonMissingValidationErrors(['supply.'.$other_type->id]);

        $send([$supplies['UNO'], $supplies['TRES']])->assertJsonMissingValidationErrors(['supply.'.$type->id, 'supply.'.$other_type->id]);
    }

    public function test_a_transformation_does_not_take_a_deactivated_trademark_or_subcategory(): void
    {
        $this->actingAs($this->makeUser(['technical_sheets.transformations.store']), 'sanctum');
        $trademark = $this->make('Trademark', ['name' => 'ZTEST MARCA', 'description' => 'ZTEST A', 'settings' => ['validations' => []]]);
        $gone_trademark = $this->make('Trademark', ['name' => 'ZTEST MARCA OTRA', 'description' => 'ZTEST B', 'settings' => ['validations' => []]]);
        $subcategory = $this->make('Subcategory', ['name' => 'ZTEST SUBCATEGORIA', 'description' => 'ZTEST']);
        $gone_subcategory = $this->make('Subcategory', ['name' => 'ZTEST SUBCATEGORIA DOS', 'description' => 'ZTEST DOS']);

        $gone_trademark->delete();
        $gone_subcategory->delete();

        $send = fn ($trademark_id, $subcategory_id) => $this->postJson('/api/technical_sheets/transformations/store', [
            'product' => ['code' => 'ZTC3', 'trademark_id' => $trademark_id, 'subcategory_id' => $subcategory_id],
            'product_stara' => ['code' => 'ZTC4', 'subcategory_id' => $subcategory_id],
        ])->assertStatus(422);

        $send($gone_trademark->id, $gone_subcategory->id)->assertJsonValidationErrors(['product.trademark_id', 'product.subcategory_id', 'product_stara.subcategory_id']);
        $send($trademark->id, $subcategory->id)->assertJsonMissingValidationErrors(['product.trademark_id', 'product.subcategory_id', 'product_stara.subcategory_id']);
    }
}
