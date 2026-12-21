<?php

namespace Tests\Feature;

use App\Models\Operation;
use App\Models\Process;
use App\Models\Subprocess;
use App\Models\TechnicalSheetDetail;
use App\Services\ProductivityDetailService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Con qué subprocesos nace una ficha: los automáticos que aplican (la línea básica) y el subproceso «según la ficha» por donde
 * empieza la cadena de un proceso en secuencia, sin repetir lo que la ficha ya trae. Una operación que abre la línea después
 * de ese inicio (RESINA) lo excluye: no nace con él y, si la ficha trae los dos, es un error en el subproceso.
 */
class TechnicalSheetDefaultDetailsTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private Process $process;

    private Subprocess $start;

    private Subprocess $wash;

    private Subprocess $spin;

    private Subprocess $chemical;

    private Subprocess $optional;

    private Operation $opener;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        $this->process = $this->make('Process', ['name' => 'ZTEST PROCESO LINEA', 'description' => 'ZTEST', 'settings' => ['subprocesses' => true, 'subprocess_flow' => 'sequence', 'in_technical_sheet' => true, 'in_production_order' => true]]);
        $this->start = $this->subprocess('ZTEST MANUALIDADES', ['in_technical_sheet' => true, 'operations' => true]);
        $this->wash = $this->subprocess('ZTEST LAVADO', ['in_technical_sheet' => false, 'operations' => true]);
        $this->spin = $this->subprocess('ZTEST CENTRIFUGADO', ['in_technical_sheet' => false, 'only_after_previous' => true]);
        $this->chemical = $this->subprocess('ZTEST QUIMICOS', ['in_technical_sheet' => false, 'operations' => true]);
        $this->optional = $this->subprocess('ZTEST ARRUGAS', ['in_technical_sheet' => true]);
        $this->start->after_subprocesses()->sync([$this->wash->id]);
        $this->wash->after_subprocesses()->sync([$this->spin->id]);
        $this->spin->after_subprocesses()->sync([$this->chemical->id, $this->optional->id]);

        $this->opener = $this->make('Operation', ['name' => 'ZTEST RESINA', 'description' => 'ZTEST', 'settings' => ['in_technical_sheet' => true, 'in_production_order' => true]]);
        $this->opener->subprocess()->sync([$this->chemical->id]);
        $this->opener->after_subprocesses()->sync([$this->wash->id]);
    }

    private function subprocess(string $name, array $settings): Subprocess
    {
        $subprocess = $this->make('Subprocess', ['name' => $name, 'description' => 'ZTEST', 'settings' => $settings + ['operations' => false, 'in_production_order' => true]]);
        $subprocess->process()->sync([$this->process->id]);

        return $subprocess;
    }

    private function service(): ProductivityDetailService
    {
        return app()->make(ProductivityDetailService::class);
    }

    private function defaults(array $technical_sheet_details): array
    {
        return collect($this->service()->sheetDefaultDetails($technical_sheet_details, null))->pluck('model_id')->all();
    }

    private function detail(string $model_type, int $model_id, string $status = TechnicalSheetDetail::PENDING): array
    {
        return ['model_type' => $model_type, 'model_id' => $model_id, 'status' => $status];
    }

    public function test_sheet_is_born_with_the_chain_start_and_the_automatic_subprocesses(): void
    {
        $ids = $this->defaults([$this->detail(Process::class, $this->process->id)]);

        $this->assertEqualsCanonicalizing([$this->start->id, $this->wash->id, $this->spin->id, $this->chemical->id], $ids);
        $this->assertNotContains($this->optional->id, $ids);
    }

    public function test_details_take_the_status_of_their_process_and_come_without_values(): void
    {
        $detail = collect($this->service()->sheetDefaultDetails([$this->detail(Process::class, $this->process->id, TechnicalSheetDetail::REVIEW)], null))->firstWhere('model_id', $this->wash->id);

        $this->assertSame(Subprocess::class, $detail['model_type']);
        $this->assertSame(TechnicalSheetDetail::REVIEW, $detail['status']);
        $this->assertFalse($detail['settings']['dinamic']['insert_values']);
        $this->assertSame([], $detail['settings']['dinamic']['values']);
    }

    public function test_what_the_sheet_already_brings_is_not_repeated(): void
    {
        $sent = [$this->detail(Process::class, $this->process->id), $this->detail(Subprocess::class, $this->wash->id)];

        $this->assertEqualsCanonicalizing([$this->start->id, $this->spin->id, $this->chemical->id], $this->defaults($sent));
    }

    public function test_a_process_that_is_not_in_the_sheet_adds_nothing(): void
    {
        $this->assertSame([], $this->defaults([]));
    }

    public function test_with_the_operation_that_opens_the_line_the_chain_start_is_not_added(): void
    {
        $sent = [$this->detail(Process::class, $this->process->id), $this->detail(Operation::class, $this->opener->id)];

        $this->assertEqualsCanonicalizing([$this->wash->id, $this->spin->id, $this->chemical->id], $this->defaults($sent));
    }

    public function test_the_operation_that_opens_the_line_and_the_chain_start_together_are_an_error(): void
    {
        $keys = collect([Subprocess::class.':'.$this->start->id, Operation::class.':'.$this->opener->id]);

        $errors = $this->service()->sheetSequenceErrors($keys, null);

        $this->assertSame('Si lleva ZTEST RESINA, no puede llevar ZTEST MANUALIDADES: quítalo de la ficha.', $errors[$this->start->id] ?? null);
        $this->assertArrayNotHasKey($this->start->id, $this->service()->sheetSequenceErrors(collect([Subprocess::class.':'.$this->start->id]), null));
    }
}
