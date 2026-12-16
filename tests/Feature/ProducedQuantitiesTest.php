<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\MovementDetailQuantity;
use App\Models\Process;
use App\Models\ProductivityDetail;
use App\Models\ProductivityDetailModel;
use App\Models\Stop;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use OwenIt\Auditing\Models\Audit;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Lo producido por un trabajo vive en movement_detail_quantities sin talla y se vincula por productivity_detail_models.
 * Lo recibido siempre tiene talla: estas pruebas aseguran que lo producido nunca se suma como recibido y que las
 * operaciones sobre empleados y paradas no tocan sus vínculos.
 */
class ProducedQuantitiesTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        $this->makeLot();
    }

    /** Movimiento del mismo lote en otro proceso (el lote solo tiene un movimiento por proceso). */
    private function otherMovement(string $name): Movement
    {
        $process = $this->make('Process', ['name' => 'ZTEST PROCESO '.$name, 'description' => 'ZTEST', 'settings' => [
            'subprocesses' => false, 'subprocess_flow' => 'sequence', 'in_technical_sheet' => false, 'in_production_order' => false, 'color' => null,
            'any_workstation' => false, 'reprocesses' => false, 'holding' => false,
        ]]);

        return $this->make('Movement', ['model_type' => Process::class, 'model_id' => $process->id, 'production_order_detail_id' => $this->movement->production_order_detail_id]);
    }

    public function test_received_sums_ignore_produced_rows(): void
    {
        $work = $this->makeWork();
        $this->makeProduced($work, $this->received, 140);

        $this->assertSame(100, (int) $this->received->movement_detail_quantities()->sum('quantity'));
        $this->assertSame(100, (int) $this->received->fresh()->movement_detail_quantities->sum('quantity'));
        $this->assertSame(100, (int) MovementDetailQuantity::where('movement_detail_id', $this->received->id)->sum('quantity'));
        $this->assertSame(2, MovementDetailQuantity::where('movement_detail_id', $this->received->id)->count());
        $this->assertSame(1, MovementDetail::whereHas('movement_detail_quantities')->whereKey($this->received->id)->count());
        $this->assertSame(140, (int) MovementDetailQuantity::produced()->where('movement_detail_id', $this->received->id)->sum('quantity'));
    }

    public function test_stock_is_the_same_with_and_without_produced_rows(): void
    {
        $target = $this->otherMovement('DESTINO');

        // Todo lo recibido salió: no queda stock en el movimiento
        $sent = $this->make('MovementDetail', ['movement_id' => $target->id, 'model_type' => Movement::class, 'model_id' => $this->movement->id, 'status' => MovementDetail::APPROVED]);
        foreach ($this->received->movement_detail_quantities as $quantity) {
            $this->make('MovementDetailQuantity', ['movement_detail_id' => $sent->id, 'size_id' => $quantity->size_id, 'quantity' => $quantity->quantity]);
        }

        $this->assertFalse(Movement::withStock()->whereKey($this->movement->id)->exists());

        $work = $this->makeWork();
        $this->makeProduced($work, $this->received, 140);
        $this->makeProduced($this->makeWork(), $this->received, 100);

        $this->assertFalse(Movement::withStock()->whereKey($this->movement->id)->exists(), 'Las unidades producidas se sumaron como recibidas');

        // Con stock real también queda igual
        $kept = $this->otherMovement('CON STOCK');
        $kept_detail = $this->make('MovementDetail', ['movement_id' => $kept->id, 'status' => MovementDetail::APPROVED]);
        $this->make('MovementDetailQuantity', ['movement_detail_id' => $kept_detail->id, 'size_id' => $this->received->movement_detail_quantities->first()->size_id, 'quantity' => 30]);

        $this->assertTrue(Movement::withStock()->whereKey($kept->id)->exists());
        $this->makeProduced($work, $kept_detail, 30);
        $this->assertTrue(Movement::withStock()->whereKey($kept->id)->exists());
    }

    public function test_produced_relation_returns_only_the_rows_of_that_work(): void
    {
        $one = $this->makeWork();
        $two = $this->makeWork();
        $row = $this->makeProduced($one, $this->received, 7);
        $this->makeProduced($two, $this->received, 9);

        $this->assertSame([$row->id], $one->produced_quantities()->pluck('movement_detail_quantities.id')->all());
        $this->assertSame(7, (int) $one->produced_quantities()->sum('movement_detail_quantities.quantity'));
        $this->assertSame(9, (int) $two->produced_quantities()->sum('movement_detail_quantities.quantity'));
    }

    public function test_recreating_employees_keeps_the_produced_links(): void
    {
        $work = $this->makeWork();
        $row = $this->makeProduced($work, $this->received, 5);

        $employee = $this->employee();
        $work->models()->create(['model_type' => Employee::class, 'model_id' => $employee->id, 'settings' => []]);

        // Lo que hace el registro al reemplazar empleados
        $work->models()->where('model_type', Employee::class)->delete();
        $work->models()->create(['model_type' => Employee::class, 'model_id' => $this->employee()->id, 'settings' => []]);

        $this->assertSame(1, $work->models()->where('model_type', MovementDetailQuantity::class)->count());
        $this->assertSame(1, $work->employees()->count());
        $this->assertSame([$row->id], $work->produced_quantities()->pluck('movement_detail_quantities.id')->all());
    }

    public function test_employees_and_stops_do_not_see_the_produced_links(): void
    {
        $work = $this->makeWork();
        $this->makeProduced($work, $this->received, 5);

        $this->assertSame(0, $work->employees()->count());
        $this->assertSame(0, $work->stops()->count());
        $this->assertSame(0, ProductivityDetailModel::where('model_type', Stop::class)->where('productivity_detail_id', $work->id)->count());
        $this->assertCount(0, app(\App\Services\ProductivityDetailService::class)->busyEmployeeIds());
    }

    public function test_deleting_a_work_deletes_its_produced_rows_only(): void
    {
        $one = $this->makeWork();
        $two = $this->makeWork();
        $mine = $this->makeProduced($one, $this->received, 5);
        $other = $this->makeProduced($two, $this->received, 6);

        $one->delete();

        $this->assertNull(MovementDetailQuantity::produced()->find($mine->id));
        $this->assertNotNull(MovementDetailQuantity::produced()->find($other->id));
        $this->assertSame(0, ProductivityDetailModel::where('productivity_detail_id', $one->id)->count());
        $this->assertSame(1, ProductivityDetail::whereKey($two->id)->count());
        $this->assertSame(2, MovementDetailQuantity::where('movement_detail_id', $this->received->id)->count());
    }

    public function test_produced_rows_are_not_audited_but_received_rows_are(): void
    {
        $work = $this->makeWork();
        $row = $this->makeProduced($work, $this->received, 5);

        MovementDetailQuantity::produced()->whereKey($row->id)->first()->update(['quantity' => 6]);

        $this->assertSame(0, Audit::where('auditable_type', MovementDetailQuantity::class)->where('auditable_id', $row->id)->count());
        $received_row = $this->received->movement_detail_quantities->first();
        $this->assertGreaterThan(0, Audit::where('auditable_type', MovementDetailQuantity::class)->where('auditable_id', $received_row->id)->count());
    }
}
