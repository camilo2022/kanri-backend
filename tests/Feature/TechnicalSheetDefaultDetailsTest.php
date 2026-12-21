<?php

namespace Tests\Feature;

use App\Models\Process;
use App\Models\Subprocess;
use App\Models\TechnicalSheetDetail;
use App\Services\ProductivityDetailService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Con qué subprocesos nace una ficha: los marcados «Viene en la ficha desde que se crea» (línea básica) y los automáticos que
 * aplican con ellos (el centrifugado entra porque el lavado ya viene), sin repetir lo que la ficha ya trae.
 */
class TechnicalSheetDefaultDetailsTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private Process $process;

    private Subprocess $wash;

    private Subprocess $spin;

    private Subprocess $review;

    private Subprocess $chosen;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        $this->process = $this->make('Process', ['name' => 'ZTEST PROCESO LINEA', 'description' => 'ZTEST', 'settings' => ['subprocesses' => true, 'subprocess_flow' => 'sequence', 'in_technical_sheet' => true, 'in_production_order' => true]]);
        $this->wash = $this->subprocess('ZTEST LAVADO', ['in_technical_sheet' => true, 'default_in_technical_sheet' => true, 'operations' => true]);
        $this->spin = $this->subprocess('ZTEST CENTRIFUGADO', ['in_technical_sheet' => false, 'only_after_previous' => true]);
        $this->review = $this->subprocess('ZTEST REVISION', ['in_technical_sheet' => false]);
        $this->chosen = $this->subprocess('ZTEST ARRUGAS', ['in_technical_sheet' => true]);
        $this->wash->after_subprocesses()->sync([$this->spin->id]);
    }

    private function subprocess(string $name, array $settings): Subprocess
    {
        $subprocess = $this->make('Subprocess', ['name' => $name, 'description' => 'ZTEST', 'settings' => $settings + ['operations' => false, 'in_production_order' => true]]);
        $subprocess->process()->sync([$this->process->id]);

        return $subprocess;
    }

    private function defaults(array $technical_sheet_details): array
    {
        return app(ProductivityDetailService::class)->sheetDefaultDetails($technical_sheet_details, null);
    }

    private function processDetail(string $status = TechnicalSheetDetail::PENDING): array
    {
        return ['model_type' => Process::class, 'model_id' => $this->process->id, 'status' => $status];
    }

    public function test_sheet_is_born_with_the_basic_line_and_its_automatic_subprocesses(): void
    {
        $ids = collect($this->defaults([$this->processDetail()]))->pluck('model_id');

        $this->assertEqualsCanonicalizing([$this->wash->id, $this->spin->id, $this->review->id], $ids->all());
        $this->assertNotContains($this->chosen->id, $ids->all());
    }

    public function test_details_take_the_status_of_their_process_and_come_without_values(): void
    {
        $detail = collect($this->defaults([$this->processDetail(TechnicalSheetDetail::REVIEW)]))->firstWhere('model_id', $this->wash->id);

        $this->assertSame(Subprocess::class, $detail['model_type']);
        $this->assertSame(TechnicalSheetDetail::REVIEW, $detail['status']);
        $this->assertFalse($detail['settings']['dinamic']['insert_values']);
        $this->assertSame([], $detail['settings']['dinamic']['values']);
    }

    public function test_what_the_sheet_already_brings_is_not_repeated(): void
    {
        $sent = [$this->processDetail(), ['model_type' => Subprocess::class, 'model_id' => $this->wash->id, 'status' => TechnicalSheetDetail::PENDING]];

        $this->assertEqualsCanonicalizing([$this->spin->id, $this->review->id], collect($this->defaults($sent))->pluck('model_id')->all());
    }

    public function test_a_process_that_is_not_in_the_sheet_adds_nothing(): void
    {
        $this->assertSame([], $this->defaults([]));
    }

    public function test_without_the_mark_the_conditioned_automatic_does_not_enter(): void
    {
        $settings = (array) $this->wash->settings;
        $settings['default_in_technical_sheet'] = false;
        $this->wash->settings = $settings;
        $this->wash->save();

        $this->assertSame([$this->review->id], collect($this->defaults([$this->processDetail()]))->pluck('model_id')->all());
    }
}
