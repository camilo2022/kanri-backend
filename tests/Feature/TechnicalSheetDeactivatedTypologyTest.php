<?php

namespace Tests\Feature;

use App\Models\Process;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;
use App\Services\CatalogService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * En una ficha existente, cada detalle acepta la tipología que ya tenía guardada aunque esté desactivada y rechaza otra
 * desactivada; el detalle sigue mostrando el nombre de la tipología guardada.
 */
class TechnicalSheetDeactivatedTypologyTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    public function test_a_detail_keeps_its_deactivated_typology_and_rejects_another_deactivated_one(): void
    {
        config(['audit.console' => true]);

        $process = $this->make('Process', ['name' => 'ZTEST PROCESO', 'description' => 'ZTEST']);
        $kept = $this->make('Typology', ['name' => 'ZTEST GUARDADA', 'description' => 'ZTEST', 'settings' => ['code' => '9881']]);
        $other = $this->make('Typology', ['name' => 'ZTEST OTRA', 'description' => 'ZTEST OTRA', 'settings' => ['code' => '9882']]);
        $active = $this->make('Typology', ['name' => 'ZTEST ACTIVA', 'description' => 'ZTEST ACTIVA', 'settings' => ['code' => '9883']]);

        Schema::disableForeignKeyConstraints();
        $sheet = new TechnicalSheet;
        $sheet->forceFill(['code' => 'ZTEST-1', 'consecutive' => 1, 'date' => now()->toDateString(), 'status' => TechnicalSheet::PENDING, 'physical_sample' => false, 'number_of_buttons' => 0, 'measure_of_waistband' => 1]
            + array_fill_keys(['product_id', 'collection_id', 'garment_type_id', 'subgroup_id', 'wash_tone_id', 'color_id', 'waistband_type_id', 'boot_type_id', 'yoke_type_id', 'back_type_id', 'pattern_maker_id'], 1))->save();
        $detail = new TechnicalSheetDetail;
        $detail->forceFill(['technical_sheet_id' => $sheet->id, 'model_type' => Process::class, 'model_id' => $process->id, 'status' => TechnicalSheetDetail::PENDING])->save();
        $detail->typology()->sync([$kept->id]);
        Schema::enableForeignKeyConstraints();

        $kept->delete();
        $other->delete();

        $errors = function ($typology) use ($sheet, $process) {
            $validator = Validator::make(['technical_sheet_details' => [['model_type' => Process::class, 'model_id' => $process->id, 'typology' => $typology]]], []);
            app(CatalogService::class)->rejectDeactivatedTypologies($validator, $sheet->id);

            return $validator->errors()->has('technical_sheet_details.0.typology');
        };

        $this->assertFalse($errors($kept->id));
        $this->assertTrue($errors($other->id));
        $this->assertFalse($errors($active->id));
        $this->assertSame('ZTEST GUARDADA', $detail->fresh()->typology->first()->name);
    }
}
