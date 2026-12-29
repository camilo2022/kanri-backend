<?php

namespace Tests\Feature;

use App\Http\Resources\Productivity\ProductivityDetail\ProductivityDetailMovementResource;
use App\Models\Movement;
use App\Models\ProductivityDetail;
use App\Models\Subprocess;
use App\Services\ProductivityDetailService;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Un puesto nunca cuenta más que su anterior en la cadena del lote, aunque el anterior ya haya finalizado: finalizar no
 * es haber hecho todo el lote.
 */
class ChainUnitsLimitTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    private ProductivityDetailService $service;

    private Subprocess $next;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        $this->makeLot();

        // ZTEST PUESTO LOTE → SIGUIENTE → ÚLTIMO (el último crea el ingreso y no se programa: no es el que se prueba)
        $this->next = $this->makeStation('ZTEST PUESTO LOTE SIGUIENTE', $this->station);
        $this->makeStation('ZTEST PUESTO LOTE ULTIMO', $this->next);

        $this->service = app(ProductivityDetailService::class);
    }

    private function makeStation(string $name, Subprocess $before): Subprocess
    {
        $station = $this->make('Subprocess', ['name' => $name, 'description' => 'ZTEST', 'settings' => [
            'operations' => false, 'in_technical_sheet' => false, 'in_production_order' => false, 'color' => null, 'productivity_measurement' => 'units', 'time_multiplier' => null,
        ]]);
        $station->process()->sync([$this->process->id]);
        $station->before_subprocesses()->attach($before->id);

        return $station;
    }

    private function workIn(Subprocess $station, int $units, ?string $end = null): ProductivityDetail
    {
        $work = $this->make('ProductivityDetail', [
            'productivity_id' => $this->shift->id,
            'model_type' => $station::class,
            'model_id' => $station->id,
            'production_order_id' => $this->order->id,
            'rule_id' => $this->rule->id,
            'start' => '2037-06-16 08:00:00',
            'end' => $end,
            'settings' => ['scanned_at' => '2037-06-16 08:01:00'],
        ]);

        if ($units > 0) {
            $this->makeProduced($work, $this->received, $units);
        }

        return $work;
    }

    public function test_the_next_station_stops_at_what_the_finished_previous_one_made(): void
    {
        $this->workIn($this->station, 3, '2037-06-16 10:00:00');
        $work = $this->workIn($this->next, 2);

        $limit = $this->service->unitsLimitOf($work, $this->process);
        $this->assertSame(3, $limit['limit']);
        $this->assertSame(1, $limit['available']);
        $this->assertSame('ZTEST PUESTO LOTE', $limit['from']);

        $this->service->plus($work, $this->process);

        try {
            $this->service->plus($work, $this->process);
            $this->fail('El +1 pasó de lo que hizo el puesto anterior');
        } catch (DomainException $exception) {
            $this->assertSame('Ya hicieron todas las unidades disponibles (3). ZTEST PUESTO LOTE todavía no ha soltado más.', $exception->getMessage());
        }

        $this->assertSame(3, $this->service->counters($this->order, $this->process, $this->next)['produced']);
    }

    public function test_the_limit_grows_when_the_previous_station_makes_more_in_another_record(): void
    {
        $this->workIn($this->station, 3, '2037-06-16 10:00:00');
        $work = $this->workIn($this->next, 3);
        $this->assertSame(0, $this->service->unitsLimitOf($work, $this->process)['available']);

        $this->workIn($this->station, 5, '2037-06-16 12:00:00');

        $this->assertSame(5, $this->service->unitsLimitOf($work, $this->process)['available']);
    }

    public function test_the_one_that_took_the_lot_is_still_limited_by_its_chain(): void
    {
        $this->workIn($this->station, 3, '2037-06-16 10:00:00');
        $work = $this->workIn($this->next, 3);
        $work->settings = ['took_lot' => true] + (array) $work->settings;
        $work->save();

        $this->assertSame(0, $this->service->unitsLimitOf($work->fresh(), $this->process)['available']);
    }

    public function test_a_previous_station_without_records_of_the_lot_does_not_limit(): void
    {
        $work = $this->workIn($this->next, 2);

        $this->assertNull($this->service->unitsLimitOf($work, $this->process));
    }

    public function test_a_previous_station_finished_without_units_does_not_limit(): void
    {
        $this->workIn($this->station, 0, '2037-06-16 10:00:00');
        $work = $this->workIn($this->next, 2);

        $this->assertNull($this->service->unitsLimitOf($work, $this->process));
    }

    public function test_the_movement_brings_the_steps_of_the_lot_and_the_step_of_each_record(): void
    {
        $one = $this->workIn($this->station, 3, '2037-06-16 10:00:00');
        $two = $this->workIn($this->next, 2);

        $movement = Movement::with(['model', 'production_order_detail' => ['production_order'], 'movement_details_input' => ['movement_detail_quantities']])->find($this->movement->id);
        $details = ProductivityDetail::with(['model', 'rule', 'stops', 'produced_quantities', 'productivity', 'employees', 'production_order', 'movement_details'])->whereKey([$one->id, $two->id])->orderBy('id')->get();
        $payload = (new ProductivityDetailMovementResource(['movement' => $movement, 'productivity_details' => $details]))->toArray(request());

        $this->assertSame(['ZTEST PUESTO LOTE', 'ZTEST PUESTO LOTE SIGUIENTE', 'ZTEST PUESTO LOTE ULTIMO'], $payload['steps']->pluck('name')->all());
        $this->assertSame([$this->station->id, $this->next->id], $payload['productivity_details']->pluck('step.model_id')->all());
        $this->assertSame([3, 2], $payload['productivity_details']->pluck('units')->all());
    }

    public function test_the_first_station_of_the_chain_has_no_limit(): void
    {
        $work = $this->workIn($this->station, 2);

        $this->assertNull($this->service->unitsLimitOf($work, $this->process));
    }
}
