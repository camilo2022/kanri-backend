<?php

namespace Tests\Feature;

use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\MovementDetailQuantity;
use App\Models\ProductivityDetail;
use App\Models\ProductivityDetailModel;
use App\Models\Subprocess;
use App\Support\AuditChanges;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

/**
 * Toques simultáneos de verdad: varios procesos PHP dan +1 al mismo trabajo y traslado a la vez. Como cada proceso tiene su propia
 * conexión, aquí no se puede usar la transacción de la prueba: se inserta un trabajo mínimo ya confirmado (sin llaves foráneas, como
 * makeUser) y se borra todo al terminar.
 */
class ProducedConcurrencyTest extends TestCase
{
    private ProductivityDetail $work;

    private MovementDetail $received;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            $this->received = MovementDetail::withoutEvents(function () {
                $detail = new MovementDetail;
                $detail->movement_id = random_int(900000, 99999999);
                $detail->status = MovementDetail::APPROVED;
                $detail->save();

                return $detail;
            });

            $this->work = new ProductivityDetail;
            $this->work->productivity_id = random_int(900000, 99999999);
            $this->work->model_type = Subprocess::class;
            $this->work->model_id = random_int(900000, 99999999);
            $this->work->production_order_id = random_int(900000, 99999999);
            $this->work->rule_id = random_int(900000, 99999999);
            $this->work->start = '2037-06-16 08:00:00';
            $this->work->settings = ['scanned_at' => '2037-06-16 08:01:00'];
            $this->work->save();
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    protected function tearDown(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            $links = ProductivityDetailModel::where('productivity_detail_id', $this->work->id)->where('model_type', MovementDetailQuantity::class);
            MovementDetailQuantity::produced()->whereIn('id', (clone $links)->select('model_id'))->delete();
            $links->delete();
            Audit::where('auditable_type', ProductivityDetail::class)->where('auditable_id', $this->work->id)->delete();
            Audit::where('auditable_type', MovementDetail::class)->where('auditable_id', $this->received->id)->delete();
            ProductivityDetail::whereKey($this->work->id)->delete();
            MovementDetail::withoutEvents(fn () => MovementDetail::whereKey($this->received->id)->delete());
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        parent::tearDown();
    }

    public function test_simultaneous_clicks_make_one_row_and_chained_audits_without_gaps_or_repeats(): void
    {
        $workers = 4;
        $clicks = 12;
        $start_at = microtime(true) + 4;
        $processes = [];
        $pipes = [];

        for ($i = 0; $i < $workers; $i++) {
            $processes[$i] = proc_open(
                [PHP_BINARY, dirname(__DIR__).'/Support/produced_click_worker.php', (string) $this->work->id, (string) $this->received->id, (string) $clicks, (string) $start_at],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes[$i],
                null,
                null,
                ['bypass_shell' => true]
            );
        }

        foreach ($processes as $i => $process) {
            $out = stream_get_contents($pipes[$i][1]);
            $err = stream_get_contents($pipes[$i][2]);
            proc_close($process);
            $this->assertSame(['errors' => 0], json_decode(trim($out), true), "El proceso {$i} falló: {$err}");
        }

        $total = $workers * $clicks;
        $rows = MovementDetailQuantity::produced()->where('movement_detail_id', $this->received->id)->get();

        $this->assertCount(1, $rows, 'Dos primeros toques a la vez crearon dos filas');
        $this->assertSame($total, (int) $rows[0]->quantity);
        $this->assertSame(1, ProductivityDetailModel::where('productivity_detail_id', $this->work->id)->where('model_type', MovementDetailQuantity::class)->count());

        $audits = Audit::where('auditable_type', ProductivityDetail::class)->where('auditable_id', $this->work->id)->where('event', 'updated')->orderBy('id')->get();
        $steps = $audits->map(fn ($audit) => [AuditChanges::producedUnits($audit->old_values), AuditChanges::producedUnits($audit->new_values)])->all();

        $this->assertCount($total, $steps, 'Falta o sobra alguna auditoría');
        foreach ($steps as $index => [$from, $to]) {
            $this->assertSame($index, $from, "La auditoría {$index} no parte del total anterior");
            $this->assertSame($index + 1, $to, "La auditoría {$index} no sube de uno en uno");
        }

        $this->assertObjectNotHasProperty('produced', $this->work->fresh()->settings);
        $this->assertCount($total, $this->work->fresh()->settings->units_at);
    }
}
