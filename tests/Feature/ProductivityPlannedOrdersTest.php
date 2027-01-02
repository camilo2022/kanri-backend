<?php

namespace Tests\Feature;

use App\Models\Subprocess;
use App\Services\ProductionPlanService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Lo programado del turno para el tablero (`planned_orders`): además de las fechas de Gestión, cuenta cada lote programado en el
 * turno mismo (registros con `settings.scheduled`), aunque ya se haya iniciado o terminado. Un inicio libre, sin programación, no.
 */
class ProductivityPlannedOrdersTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->makeLot();
    }

    private function planned()
    {
        return $this->shift->fresh()->load('productivity_details')->plannedOrders();
    }

    public function test_a_lot_scheduled_in_the_shift_counts_as_planned_after_it_was_worked(): void
    {
        $this->assertCount(0, $this->planned());

        $work = $this->makeWork(['scheduled' => ['start' => '08:00:00', 'units' => 50]]);
        $work->end = '2037-06-16 09:00:00';
        $work->save();

        $planned = $this->planned();

        $this->assertSame([$this->order->id], $planned->pluck('id')->all());
        $this->assertSame(ProductionPlanService::COMPLETE, $planned->first()->plan_progress['status']);
    }

    /** Con ingreso aprobado y sin trabajo, `progress` lo da por completo (regla de lo migrado): aquí solo se comprueba que cuenta como programado. */
    public function test_a_scheduled_lot_not_started_yet_is_planned(): void
    {
        $this->make('ProductivityDetail', [
            'productivity_id' => $this->shift->id,
            'model_type' => Subprocess::class,
            'model_id' => $this->station->id,
            'production_order_id' => $this->order->id,
            'rule_id' => $this->rule->id,
            'start' => '2037-06-16 10:00:00',
            'settings' => ['scheduled' => ['start' => '10:00:00', 'units' => 50]],
        ]);

        $planned = $this->planned();

        $this->assertSame([$this->order->id], $planned->pluck('id')->all());
        $this->assertArrayHasKey('status', $planned->first()->plan_progress);
    }

    public function test_a_free_start_without_schedule_is_not_planned(): void
    {
        $this->makeWork();

        $this->assertCount(0, $this->planned());
    }

    public function test_the_shift_detail_lists_the_scheduled_lot_once(): void
    {
        $this->makeWork(['scheduled' => ['start' => '08:00:00', 'units' => 50]]);
        $this->makeWork(['scheduled' => ['start' => '14:00:00', 'units' => 50]]);
        $user = $this->makeUser(['productivity.find']);
        $user->processes()->sync([$this->process->id]);

        $response = $this->actingAs($user->fresh(), 'sanctum')->getJson("/api/productivity/find/{$this->shift->id}")->assertOk();

        $this->assertSame([$this->order->id], array_column($response->json('data.productivity.planned_orders'), 'id'));
        $this->assertSame(ProductionPlanService::PARTIAL, $response->json('data.productivity.planned_orders.0.plan_progress.status'));
    }
}
