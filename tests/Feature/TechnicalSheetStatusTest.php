<?php

namespace Tests\Feature;

use App\Models\Process;
use App\Models\ProductionOrder;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Estados de la ficha: Pendiente → En revisión → Aprobado (con todos sus procesos Aprobado), se puede reabrir de Aprobado a
 * En revisión, cancelar si no tiene lotes y una cancelada solo vuelve a Pendiente.
 */
class TechnicalSheetStatusTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private TechnicalSheet $sheet;

    private TechnicalSheetDetail $detail;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->actingAs($this->makeUser(['technical_sheets.update']), 'sanctum');

        $process = $this->make('Process', ['name' => 'ZTEST PROCESO', 'description' => 'ZTEST']);

        Schema::disableForeignKeyConstraints();
        $this->sheet = new TechnicalSheet;
        $this->sheet->forceFill(['code' => 'ZTEST-E', 'consecutive' => 987655, 'date' => now()->toDateString(), 'status' => TechnicalSheet::PENDING, 'physical_sample' => false, 'number_of_buttons' => 0, 'measure_of_waistband' => 1, 'product_id' => 987655]
            + array_fill_keys(['collection_id', 'garment_type_id', 'subgroup_id', 'wash_tone_id', 'color_id', 'waistband_type_id', 'boot_type_id', 'yoke_type_id', 'back_type_id', 'pattern_maker_id'], 1))->save();
        Schema::enableForeignKeyConstraints();

        $this->detail = $this->make('TechnicalSheetDetail', ['technical_sheet_id' => $this->sheet->id, 'model_type' => Process::class, 'model_id' => $process->id, 'status' => TechnicalSheetDetail::PENDING]);
    }

    private function change(string $status)
    {
        return $this->putJson('/api/technical_sheets/update/'.$this->sheet->id, ['status' => $status]);
    }

    private function rejected(string $status): string
    {
        $response = $this->change($status)->assertStatus(422)->assertJsonValidationErrors(['status']);

        return $response->json('errors.status.0');
    }

    private function accepted(string $status): void
    {
        $this->change($status)->assertSuccessful();
        $this->assertSame($status, $this->sheet->fresh()->status);
    }

    public function test_the_sheet_follows_the_allowed_steps(): void
    {
        $this->assertSame('Una ficha Pendiente no puede pasar a Aprobado: solo a En revisión o Cancelado.', $this->rejected(TechnicalSheet::APPROVED));
        $this->accepted(TechnicalSheet::REVIEW);

        $this->assertSame('La ficha solo puede quedar Aprobado si todos sus procesos están Aprobado.', $this->rejected(TechnicalSheet::APPROVED));
        $this->rejected(TechnicalSheet::PENDING);

        $this->detail->status = TechnicalSheetDetail::APPROVED;
        $this->detail->save();
        $this->accepted(TechnicalSheet::APPROVED);

        $this->rejected(TechnicalSheet::PENDING);
        $this->accepted(TechnicalSheet::REVIEW);
    }

    public function test_a_sheet_with_lots_is_not_cancelled_and_a_cancelled_one_only_goes_back_to_pending(): void
    {
        $this->accepted(TechnicalSheet::REVIEW);

        Schema::disableForeignKeyConstraints();
        $order = new ProductionOrder;
        $order->forceFill(['consecutive' => 'ZT'.random_int(100000, 999999), 'cut' => 'A', 'technical_sheet_id' => $this->sheet->id, 'uuid' => (string) Str::uuid(), 'status' => ProductionOrder::APPROVED])->save();
        Schema::enableForeignKeyConstraints();

        $this->assertSame('No se puede cancelar la ficha: tiene lotes. Cancela primero sus lotes.', $this->rejected(TechnicalSheet::CANCELLED));

        $order->status = ProductionOrder::CANCELLED;
        $order->save();
        $this->accepted(TechnicalSheet::CANCELLED);

        $this->rejected(TechnicalSheet::REVIEW);
        $this->rejected(TechnicalSheet::APPROVED);
        $this->accepted(TechnicalSheet::PENDING);
    }

    public function test_the_processes_of_a_pending_sheet_do_not_change_state(): void
    {
        $detail = ['model_type' => $this->detail->model_type, 'model_id' => $this->detail->model_id, 'status' => TechnicalSheetDetail::REVIEW];

        $this->putJson('/api/technical_sheets/update/'.$this->sheet->id, ['technical_sheet_details' => [$detail]])
            ->assertStatus(422)->assertJsonValidationErrors(['technical_sheet_details.0']);
    }

    public function test_saving_without_changes_is_reported_and_a_real_change_is_saved(): void
    {
        $url = '/api/technical_sheets/update/'.$this->sheet->id;
        $detail = ['model_type' => $this->detail->model_type, 'model_id' => $this->detail->model_id, 'status' => TechnicalSheetDetail::PENDING];

        $this->putJson($url, ['technical_sheet_details' => [$detail]])
            ->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
        $this->putJson($url, ['status' => TechnicalSheet::PENDING])
            ->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');

        $this->putJson($url, ['technical_sheet_details' => [$detail], 'observation' => 'ZTEST CAMBIO'])->assertSuccessful();
        $this->assertSame('ZTEST CAMBIO', $this->sheet->fresh()->observation);
    }

    public function test_the_code_must_be_uppercase(): void
    {
        $url = '/api/technical_sheets/update/'.$this->sheet->id;

        $this->putJson($url, ['code' => 'ztest-min'])->assertStatus(422)->assertJsonValidationErrors(['code']);
        $this->putJson($url, ['code' => 'ZTEST-MAY'])->assertSuccessful();
    }
}
