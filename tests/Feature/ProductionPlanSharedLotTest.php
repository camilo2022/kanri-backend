<?php

namespace Tests\Feature;

use App\Models\Process;
use App\Models\Productivity;
use App\Models\ProductivityDetail;
use App\Models\Subprocess;
use App\Services\ProductionPlanService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Avance del plan donde cualquier puesto trabaja la referencia (Confección): los módulos se reparten el lote, así que el
 * lote está completo cuando entre todos hicieron lo recibido, sin exigir un registro en cada módulo.
 */
class ProductionPlanSharedLotTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    private Subprocess $other_station;

    private Subprocess $idle_station;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeLot();

        $this->other_station = $this->makeStation('ZTEST PUESTO LOTE DOS');
        $this->idle_station = $this->makeStation('ZTEST PUESTO LOTE TRES');
    }

    private function makeStation(string $name): Subprocess
    {
        $station = $this->make('Subprocess', ['name' => $name, 'description' => 'ZTEST', 'settings' => [
            'operations' => false, 'in_technical_sheet' => false, 'in_production_order' => false, 'color' => null, 'productivity_measurement' => 'units', 'time_multiplier' => null,
        ]]);
        $station->process()->sync([$this->process->id]);

        return $station;
    }

    private function share(bool $any_workstation): void
    {
        $settings = (array) $this->process->settings;
        $settings['any_workstation'] = $any_workstation;
        $this->process->settings = $settings;
        $this->process->save();
    }

    private function workIn(Subprocess $station, int $units, ?string $end = '2037-06-16 12:00:00'): ProductivityDetail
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
        $this->makeProduced($work, $this->received, $units);

        return $work;
    }

    private function progress(string $date = '2037-06-16'): array
    {
        return app(ProductionPlanService::class)->progress($this->order, $this->process->fresh(), $date);
    }

    public function test_the_lot_is_complete_when_two_stations_made_all_the_units(): void
    {
        $this->share(true);
        $this->workIn($this->station, 60);
        $this->workIn($this->other_station, 40);

        $progress = $this->progress();

        $this->assertSame(ProductionPlanService::COMPLETE, $progress['status']);
        $this->assertSame(['ZTEST PUESTO LOTE', 'ZTEST PUESTO LOTE DOS'], collect($progress['done'])->sort()->values()->all());
        $this->assertSame([], $progress['missing']);
    }

    public function test_the_lot_is_complete_even_with_a_work_still_open(): void
    {
        $this->share(true);
        $this->workIn($this->station, 60);
        $this->workIn($this->other_station, 40, null);

        $this->assertSame(ProductionPlanService::COMPLETE, $this->progress()['status']);
    }

    public function test_the_lot_is_partial_while_units_are_left_and_says_how_many(): void
    {
        $this->share(true);
        $this->workIn($this->station, 60);
        $this->workIn($this->other_station, 10);

        $progress = $this->progress();

        $this->assertSame(ProductionPlanService::PARTIAL, $progress['status']);
        $this->assertSame(['30 unidades'], $progress['missing']);
    }

    public function test_work_after_the_date_does_not_count(): void
    {
        $this->share(true);
        $this->workIn($this->station, 60);
        $later = $this->workIn($this->other_station, 40);

        $next_shift = new Productivity;
        $next_shift->model_type = Process::class;
        $next_shift->model_id = $this->process->id;
        $next_shift->date = '2037-06-17';
        $next_shift->start_time = '08:00';
        $next_shift->end_time = '17:00';
        $next_shift->settings = ['goal_hour' => 300];
        $next_shift->save();
        $later->productivity_id = $next_shift->id;
        $later->save();

        $progress = $this->progress('2037-06-16');

        $this->assertSame(ProductionPlanService::PARTIAL, $progress['status']);
        $this->assertSame(['ZTEST PUESTO LOTE'], $progress['done']);
        $this->assertSame(['40 unidades'], $progress['missing']);
        $this->assertSame(ProductionPlanService::COMPLETE, $this->progress('2037-06-17')['status']);
    }

    public function test_without_sharing_every_station_of_the_route_is_still_required(): void
    {
        $this->share(false);
        $this->workIn($this->station, 60);
        $this->workIn($this->other_station, 40);

        $progress = $this->progress();

        $this->assertSame(ProductionPlanService::PARTIAL, $progress['status']);
        $this->assertSame(['ZTEST PUESTO LOTE TRES'], $progress['missing']);
    }
}
