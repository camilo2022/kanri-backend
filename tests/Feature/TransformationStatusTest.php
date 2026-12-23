<?php

namespace Tests\Feature;

use App\Models\Process;
use App\Models\ProductionOrder;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * La ficha de una transformación nace con su lote: queda En revisión o Aprobado (Aprobado solo con todos sus procesos
 * Aprobado), el lote nace Pendiente o Aprobado y cada proceso trae un estado válido.
 */
class TransformationStatusTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->makeUser(['technical_sheets.transformations.store']), 'sanctum');
    }

    private function send(?string $sheet_status, array $detail_statuses = [], ?string $lot_status = ProductionOrder::PENDING)
    {
        return $this->postJson('/api/technical_sheets/transformations/store', [
            'technical_sheet' => [
                'status' => $sheet_status,
                'technical_sheet_details' => array_map(fn ($status) => ['model_type' => Process::class, 'model_id' => 1, 'status' => $status], $detail_statuses),
            ],
            'production_order' => ['status' => $lot_status],
        ])->assertStatus(422);
    }

    public function test_the_new_sheet_is_in_review_or_approved(): void
    {
        foreach ([TechnicalSheet::PENDING, TechnicalSheet::CANCELLED] as $status) {
            $this->send($status)->assertJsonValidationErrors(['technical_sheet.status' => 'La ficha nace con su lote: debe quedar En revisión o Aprobado.']);
        }

        $this->send(TechnicalSheet::REVIEW, [TechnicalSheetDetail::PENDING])->assertJsonMissingValidationErrors(['technical_sheet.status']);
    }

    public function test_the_new_sheet_is_approved_only_with_all_its_processes_approved(): void
    {
        $this->send(TechnicalSheet::APPROVED, [TechnicalSheetDetail::APPROVED, TechnicalSheetDetail::PENDING])
            ->assertJsonValidationErrors(['technical_sheet.status' => 'La ficha solo puede quedar Aprobado si todos sus procesos están Aprobado.']);

        $this->send(TechnicalSheet::APPROVED, [TechnicalSheetDetail::APPROVED, TechnicalSheetDetail::APPROVED])
            ->assertJsonMissingValidationErrors(['technical_sheet.status']);
    }

    public function test_the_lot_is_not_born_cancelled(): void
    {
        $this->send(TechnicalSheet::REVIEW, [], ProductionOrder::CANCELLED)->assertJsonValidationErrors(['production_order.status']);

        foreach ([ProductionOrder::PENDING, ProductionOrder::APPROVED] as $status) {
            $this->send(TechnicalSheet::REVIEW, [], $status)->assertJsonMissingValidationErrors(['production_order.status']);
        }
    }

    public function test_a_badly_shaped_body_answers_validation_errors(): void
    {
        $send = fn (array $data) => $this->postJson('/api/technical_sheets/transformations/store', $data)->assertStatus(422);

        $send(['product_stara' => 'abc'])->assertJsonValidationErrors(['product_stara']);
        $send(['technical_sheet' => ['technical_sheet_details' => 'abc']])->assertJsonValidationErrors(['technical_sheet.technical_sheet_details']);
        $send(['technical_sheet' => ['supplies' => 'abc']])->assertJsonValidationErrors(['technical_sheet.supplies']);
        $send(['technical_sheet' => ['supplies' => [['abc']]]])->assertJsonMissingValidationErrors(['technical_sheet.supplies']);
        $send(['production_order' => ['production_order_details' => 'abc']])->assertJsonValidationErrors(['production_order.production_order_details']);
        $send(['production_order' => ['production_order_details' => ['abc', ['destination' => 'NACIONAL'], ['model_type' => ['abc']]]]])
            ->assertJsonValidationErrors(['production_order.production_order_details.1.model_type', 'production_order.production_order_details.2.model_type']);
    }

    public function test_every_process_brings_a_valid_status(): void
    {
        $this->send(TechnicalSheet::REVIEW, ['Otro', TechnicalSheetDetail::REVIEW])
            ->assertJsonValidationErrors(['technical_sheet.technical_sheet_details.0.status'])
            ->assertJsonMissingValidationErrors(['technical_sheet.technical_sheet_details.1.status']);
    }
}
