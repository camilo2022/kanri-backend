<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\MovementDetailQuantity;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\ProductivityDetail;
use App\Models\Subprocess;
use App\Services\ProductivityDetailService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Vueltas del lote en el primer proceso (PD18): si el puesto que registra la curva cierra con el lote incompleto, lo que falta no
 * existe todavía y se trabaja en una vuelta nueva desde el primer puesto de la cadena. En esa vuelta solo cuentan los registros
 * posteriores al cierre, los puestos vuelven a ofrecer el lote y la cantidad y el tiempo son los de lo pendiente.
 */
class ProductivityLotRoundsTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    private Subprocess $spreading;

    private ProductionOrderDetail $curve;

    private ProductionOrderDetail $roll;

    private int $size_id;

    private ProductivityDetailService $service;

    /** @var array<int, string> */
    private array $tokens = [];

    /** @var array<int, Employee> */
    private array $workers = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->makeLot();
        $this->service = app(ProductivityDetailService::class);
        $this->order->technical_sheet->collection->update(['settings' => ['code' => 'ZT']]);

        // Cadena del primer proceso: un puesto por lote (como EXTENDIDO) y después el que registra la curva (como REVISIÓN CORTE)
        $this->spreading = $this->make('Subprocess', ['name' => 'ZTEST PUESTO EXTENDER', 'description' => 'ZTEST', 'settings' => [
            'operations' => false, 'in_technical_sheet' => false, 'in_production_order' => false, 'color' => null, 'productivity_measurement' => 'lots', 'time_multiplier' => null,
        ]]);
        $this->spreading->process()->sync([$this->process->id]);
        $this->station->before_subprocesses()->attach($this->spreading->id);

        // El lote llega sin ingresos y con una curva planeada de 4 unidades en una talla
        MovementDetailQuantity::where('movement_detail_id', $this->received->id)->delete();
        $this->received->forceDelete();
        $this->movement->forceDelete();

        $this->curve = $this->order->production_order_details_product()->first();
        $quantities = $this->curve->production_order_detail_quantities()->orderBy('id')->get();
        $quantities[0]->update(['quantity' => 4]);
        $quantities[1]->delete();
        $this->size_id = $quantities[0]->size_id;

        foreach ([$this->spreading, $this->station] as $workstation) {
            $this->tokens[$workstation->id] = (string) Str::uuid();
            $workstation->settings = array_merge((array) $workstation->settings, ['uuid' => $this->tokens[$workstation->id]]);
            $workstation->save();
            $this->workers[$workstation->id] = $this->employee(['workstation_id' => $workstation->id]);
        }

        $this->shift->date = today()->format('Y-m-d');
        $this->shift->start_time = '00:00:00';
        $this->shift->end_time = '23:59:59';
        $this->shift->settings = ['goal_hour' => 300];
        $this->shift->save();

        $this->roll = $this->makeRoll();

        $user = $this->makeUser(['productivity.workstation', 'productivity.store', 'productivity.productivity_details.store']);
        $user->processes()->sync([$this->process->id]);
        $this->actingAs($user, 'sanctum');
    }

    private function start(Subprocess $workstation)
    {
        return $this->postJson("/api/productivity/details/workstation/{$this->tokens[$workstation->id]}/start", [
            'production_order' => $this->order->uuid,
            'employees' => [$this->workers[$workstation->id]->id],
        ]);
    }

    /** Trabaja el lote en el puesto por lote: inicia y finaliza. */
    private function spread(): ProductivityDetail
    {
        $this->start($this->spreading)->assertCreated();
        $this->postJson("/api/productivity/details/workstation/{$this->tokens[$this->spreading->id]}/finish", [])->assertOk();

        return ProductivityDetail::where('production_order_id', $this->order->id)->where('model_id', $this->spreading->id)->latest('id')->firstOrFail();
    }

    /** Registra unidades en el puesto que registra la curva. */
    private function tally(int $units, ?bool $lot_complete = null, float $meters = 10): void
    {
        $this->start($this->station)->assertCreated();
        $this->finish($units, $lot_complete, ['used' => $meters])->assertOk();
    }

    private function finish(int $units, ?bool $lot_complete, array $roll)
    {
        return $this->postJson("/api/productivity/details/workstation/{$this->tokens[$this->station->id]}/finish", array_merge(
            ['quantities' => [['production_order_detail_id' => $this->curve->id, 'size_id' => $this->size_id, 'quantity' => $units]]],
            ['rolls' => [['production_order_detail_id' => $this->roll->id] + $roll]],
            $lot_complete === null ? [] : ['lot_complete' => $lot_complete],
        ));
    }

    private function offered(Subprocess $workstation): bool
    {
        return ProductionOrder::programmableIn($this->process->id, $workstation)->whereKey($this->order->id)->exists();
    }

    public function test_an_incomplete_lot_opens_a_new_round_from_the_first_workstation(): void
    {
        $first = $this->spread();
        $this->assertArrayNotHasKey('part', (array) $first->settings->standard, 'la primera vuelta es el lote entero');
        $this->assertFalse($this->offered($this->spreading));

        $this->tally(3, false);

        $this->assertSame(1, $this->service->lotUnitsIn($this->order, $this->process), 'la vuelta nueva es por lo pendiente');
        $this->assertNull($this->service->registeredDetail($this->order, $this->spreading), 'lo de la vuelta anterior no cuenta');
        $this->assertTrue($this->offered($this->spreading), 'el primer puesto vuelve a ofrecer el lote');
        $this->assertFalse($this->offered($this->station), 'el siguiente espera a que el anterior se programe o se trabaje en esta vuelta');

        $blocked = $this->start($this->station)->assertStatus(422);
        $this->assertStringContainsString('no ha pasado por ZTEST PUESTO EXTENDER', $blocked->json('errors.production_order.0'));

        $second = $this->spread();
        $this->assertEquals(['units' => 1, 'of' => 4], (array) $second->settings->standard->part);
        $this->assertEqualsWithDelta(
            $this->service->standardMinutes($first, 1) / 4,
            $this->service->standardMinutes($second, 1),
            0.0001,
            'el tiempo del lote se prorratea a lo pendiente'
        );
        $this->assertTrue($this->offered($this->station));

        $this->tally(1);

        $this->assertTrue($this->service->lotComplete($this->order));
        $this->assertFalse($this->offered($this->spreading));
        $this->assertFalse($this->offered($this->station));
        $this->start($this->spreading)->assertStatus(422);
    }

    public function test_several_rounds_in_a_row_each_one_for_what_is_still_pending(): void
    {
        $this->spread();
        $this->tally(2, false);
        $this->assertSame(2, $this->service->lotUnitsIn($this->order, $this->process));

        $this->spread();
        $this->tally(1, false);
        $this->assertSame(1, $this->service->lotUnitsIn($this->order, $this->process));
        $this->start($this->station)->assertStatus(422);

        $third = $this->spread();
        $this->assertEquals(['units' => 1, 'of' => 4], (array) $third->settings->standard->part);
        $this->tally(1);

        $this->assertTrue($this->service->lotComplete($this->order));
        $this->assertSame(3, ProductivityDetail::where('production_order_id', $this->order->id)->where('model_id', $this->spreading->id)->whereNotNull('end')->count());
    }

    public function test_the_chain_schedule_plans_the_new_round_in_the_same_shift(): void
    {
        $this->process->settings = array_merge((array) $this->process->settings, ['productivity_measurement' => 'lots']);
        $this->process->save();

        $this->spread();
        $this->tally(3, false);

        $rows = collect($this->postJson("/api/productivity/details/schedule/{$this->shift->id}", ['preview' => true, 'production_orders' => [[
            'id' => $this->order->id,
            'removed' => [],
            'employees' => [
                Subprocess::class.':'.$this->spreading->id => [$this->workers[$this->spreading->id]->id],
                Subprocess::class.':'.$this->station->id => [$this->workers[$this->station->id]->id],
            ],
        ]]])->assertOk()->json('data.rows'));

        $this->assertCount(2, $rows->where('started', true), 'lo trabajado en la vuelta anterior queda como historial');
        $planned = $rows->where('started', false)->values();
        $this->assertEqualsCanonicalizing([$this->spreading->id, $this->station->id], $planned->pluck('model_id')->all(), 'los dos puestos se vuelven a programar');
        $this->assertSame([1, 1], $planned->pluck('units')->all(), 'por lo pendiente, no por la curva completa');
    }

    public function test_the_fabric_of_an_incomplete_lot_stays_reserved_and_its_meters_add_up(): void
    {
        $supply = $this->roll->model;
        $this->spread();
        $this->start($this->station)->assertCreated();

        $this->finish(3, false, ['used' => 50, 'redistribute' => [['production_order_id' => $this->order->id, 'quantity' => 5]]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['rolls.0.redistribute' => 'Al lote le faltan unidades: la tela que sobra queda reservada para él y no se puede redistribuir.']);
        $this->finish(3, false, ['used' => 0])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['rolls.0.used' => 'Se registran unidades: indica los metros de tela utilizados.']);
        $this->finish(3, false, ['used' => 50])->assertOk();

        $this->assertSame(50.0, (float) $this->roll->fresh()->settings->used);
        $this->assertTrue($this->order->fresh()->lotIncomplete());
        $this->assertSame(100.0, $supply->committedMeters(), 'con el lote incompleto, otra orden no puede tomar el sobrante');

        $this->spread();
        $this->start($this->station)->assertCreated();
        $this->finish(1, null, ['used' => 51])->assertStatus(422)->assertJsonValidationErrors(['rolls.0.used']);
        $this->finish(1, null, ['used' => 8])->assertOk();

        $this->assertSame(58.0, (float) $this->roll->fresh()->settings->used, 'los metros de cada vuelta se suman');
        $this->assertFalse($this->order->fresh()->lotIncomplete());
        $this->assertSame(58.0, $supply->committedMeters(), 'con el lote completo, lo que no se utilizó queda libre');
    }

    public function test_a_lot_completed_in_one_round_works_as_before(): void
    {
        $this->spread();
        $this->start($this->spreading)->assertStatus(422);
        $this->tally(4);

        $this->assertSame(0, $this->service->roundStart($this->order));
        $this->assertNull($this->service->roundPart($this->order, $this->process));
        $this->assertNotNull($this->service->registeredDetail($this->order, $this->spreading));
        $this->assertFalse($this->offered($this->spreading));
        $this->assertFalse($this->offered($this->station));
        $this->start($this->spreading)->assertStatus(422);
        $this->start($this->station)->assertStatus(422);
    }
}
