<?php

namespace Tests\Feature;

use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\Process;
use App\Models\ProductionOrderDetail;
use App\Models\Productivity;
use App\Models\Subprocess;
use App\Services\ProductionPlanService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Dónde está un lote respecto a un proceso: ya le llegaron unidades, tiene un traslado por aceptar, sigue en un proceso anterior o
 * ya pasó de largo. La programación del turno muestra deshabilitado lo que Gestión dejó para ese día y todavía no llega, y Gestión
 * no deja poner fecha en un proceso del que el lote ya pasó.
 */
class ProductionPlanStandingTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    private Process $first;

    private Process $next;

    private Process $last;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeLot();

        $settings = ['subprocesses' => true, 'subprocess_flow' => 'sequence', 'in_technical_sheet' => true, 'in_production_order' => true, 'color' => null, 'any_workstation' => false, 'reprocesses' => false, 'holding' => false];
        $this->first = $this->make('Process', ['name' => 'ZTEST PRIMERO', 'description' => 'ZTEST', 'settings' => $settings]);
        $this->next = $this->make('Process', ['name' => 'ZTEST SIGUIENTE', 'description' => 'ZTEST', 'settings' => $settings]);
        $this->last = $this->make('Process', ['name' => 'ZTEST ULTIMO', 'description' => 'ZTEST', 'settings' => $settings]);

        // ZTEST PRIMERO → ZTEST PROCESO LOTE (donde están las 100 unidades) → ZTEST SIGUIENTE → ZTEST ULTIMO
        $this->process->before_processes()->sync([$this->first->id]);
        $this->next->before_processes()->sync([$this->process->id]);
        $this->last->before_processes()->sync([$this->next->id]);
    }

    private function sendTo(Process $process, string $status, int $units): MovementDetail
    {
        $movement = $this->make('Movement', ['model_type' => Process::class, 'model_id' => $process->id, 'production_order_detail_id' => $this->movement->production_order_detail_id]);
        $detail = $this->make('MovementDetail', ['movement_id' => $movement->id, 'model_type' => Movement::class, 'model_id' => $this->movement->id, 'status' => $status]);
        $this->make('MovementDetailQuantity', ['movement_detail_id' => $detail->id, 'size_id' => $this->received->movement_detail_quantities()->first()->size_id, 'quantity' => $units]);

        return $detail;
    }

    private function standing(Process $process): array
    {
        return (new ProductionPlanService)->standing($this->order, $process);
    }

    public function test_a_lot_with_units_in_the_process_is_here(): void
    {
        $this->assertSame(ProductionPlanService::HERE, $this->standing($this->process)['status']);
    }

    public function test_a_lot_still_in_a_previous_process_has_not_arrived_and_says_where_it_is(): void
    {
        $this->assertSame(['status' => ProductionPlanService::NOT_ARRIVED, 'processes' => ['ZTEST PROCESO LOTE']], $this->standing($this->next));
        $this->assertSame(['status' => ProductionPlanService::NOT_ARRIVED, 'processes' => ['ZTEST PROCESO LOTE']], $this->standing($this->last));
    }

    public function test_a_transfer_waiting_to_be_accepted_is_told_apart(): void
    {
        $this->sendTo($this->next, MovementDetail::PENDING, 100);

        $this->assertSame(ProductionPlanService::PENDING_TRANSFER, $this->standing($this->next)['status']);
    }

    public function test_once_accepted_the_lot_is_here_and_has_passed_the_previous_one(): void
    {
        $this->sendTo($this->next, MovementDetail::APPROVED, 100);

        $this->assertSame(ProductionPlanService::HERE, $this->standing($this->next)['status']);
        $this->assertSame(ProductionPlanService::NOT_ARRIVED, $this->standing($this->last)['status']);
    }

    public function test_a_lot_whose_units_are_all_further_on_is_ahead_except_in_the_first_process(): void
    {
        $this->sendTo($this->last, MovementDetail::APPROVED, 100);

        $this->assertSame(['status' => ProductionPlanService::AHEAD, 'processes' => ['ZTEST ULTIMO']], $this->standing($this->next));
        $this->assertSame(ProductionPlanService::NOT_ARRIVED, $this->standing($this->first)['status'], 'en el primer proceso las unidades nacen ahí: nunca es «ya pasó»');
    }

    public function test_a_lot_that_still_has_units_behind_is_not_ahead(): void
    {
        $this->sendTo($this->last, MovementDetail::APPROVED, 40);

        $this->assertSame(['status' => ProductionPlanService::NOT_ARRIVED, 'processes' => ['ZTEST PROCESO LOTE']], $this->standing($this->next));
    }

    public function test_the_shift_selector_gets_what_was_planned_for_the_day_and_has_not_arrived(): void
    {
        $station = $this->make('Subprocess', ['name' => 'ZTEST PUESTO SIGUIENTE', 'description' => 'ZTEST', 'settings' => ['operations' => false, 'in_technical_sheet' => false, 'in_production_order' => false, 'color' => null, 'productivity_measurement' => 'units', 'time_multiplier' => null]]);
        $station->process()->sync([$this->next->id]);

        $shift = new Productivity;
        $shift->model_type = Process::class;
        $shift->model_id = $this->next->id;
        $shift->date = '2037-06-16';
        $shift->start_time = '08:00';
        $shift->end_time = '17:00';
        $shift->settings = ['goal_hour' => 300];
        $shift->save();

        ProductionOrderDetail::create(['production_order_id' => $this->order->id, 'model_type' => Process::class, 'model_id' => $this->next->id, 'settings' => ['date' => '2037-06-16']]);

        $user = $this->makeUser(['technical_sheets.production_orders.all']);
        $user->processes()->sync([$this->next->id]);
        $query = http_build_query(['process_id' => $this->next->id, 'model_type' => Subprocess::class, 'model_id' => $station->id, 'productivity_id' => $shift->id, 'pending_previous' => 1]);

        $waiting = $this->actingAs($user->fresh(), 'sanctum')->getJson('/api/technical_sheets/production_orders/all?'.$query)->assertOk()->json('data.waiting');

        $this->assertCount(1, $waiting);
        $this->assertSame($this->order->id, $waiting[0]['id']);
        $this->assertSame('2037-06-16', $waiting[0]['planned_date']);
        $this->assertSame(['status' => ProductionPlanService::NOT_ARRIVED, 'processes' => ['ZTEST PROCESO LOTE']], $waiting[0]['waiting']);

        $this->sendTo($this->next, MovementDetail::PENDING, 100);
        $pending = $this->actingAs($user->fresh(), 'sanctum')->getJson('/api/technical_sheets/production_orders/all?'.$query)->assertOk()->json('data.waiting');

        $this->assertSame(ProductionPlanService::PENDING_TRANSFER, $pending[0]['waiting']['status']);
    }
}
