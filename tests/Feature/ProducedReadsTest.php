<?php

namespace Tests\Feature;

use App\Http\Resources\Productivity\ProductivityDetail\ProductivityDetailMovementResource;
use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\MovementDetailQuantity;
use App\Models\ProductivityDetail;
use App\Services\ProductivityDetailService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Lecturas de lo producido (solo desde las filas sin talla) y del estándar (solo desde settings.standard, sin respaldo a la
 * regla ni a los botones de hoy).
 */
class ProducedReadsTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    private ProductivityDetailService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeLot();
        $this->service = app(ProductivityDetailService::class);
    }

    private function standard(array $capacities = [['people' => 1, 'time' => 30, 'time_unit' => 'seg']], array $factor = ['mode' => 'none', 'value' => 1]): array
    {
        return ['measurement' => 'units', 'capacities' => $capacities, 'factor' => $factor];
    }

    public function test_the_counters_read_the_rows_and_not_the_json(): void
    {
        // El JSON no trae nada (o trae otra cosa): mandan las filas
        $work = $this->makeWork(['produced' => [(string) $this->received->id => 5]]);
        $this->makeProduced($work, $this->received, 12);

        $counters = $this->service->counters($this->order, $this->process, $this->station);

        $this->assertSame(12, $counters['produced']);
        $this->assertSame(100, $counters['received']);
        $this->assertSame(12, $this->service->producedBy($work->fresh()));
        $this->assertSame(88, $this->service->unitsToDo($this->order, $this->station, $this->process));
        $this->assertSame([$this->received->id => 12], $this->service->stepProduced($this->order, $this->station, $this->process));
    }

    public function test_a_step_adds_the_rows_of_all_its_works_and_never_those_of_another_lot(): void
    {
        $one = $this->makeWork();
        $two = $this->makeWork();
        $this->makeProduced($one, $this->received, 10);
        $this->makeProduced($two, $this->received, 25);

        $this->assertSame(35, array_sum($this->service->stepProduced($this->order, $this->station, $this->process)));
        $this->assertSame(10, $this->service->producedBy($one));
        $this->assertSame(25, $this->service->producedBy($two));
    }

    public function test_the_minus_reads_the_rows(): void
    {
        $work = $this->makeWork();
        $this->makeProduced($work, $this->received, 2);

        $this->service->minus($work, $this->process);

        $this->assertSame(1, $this->service->producedBy($work->fresh()));

        $this->service->minus($work, $this->process);

        $this->expectException(DomainException::class);
        $this->service->minus($work, $this->process);
    }

    public function test_a_step_that_runs_the_lot_twice_counts_double_what_it_received(): void
    {
        $service = new class extends ProductivityDetailService
        {
            public function passes($production_order, $step, $process, $marked = null): int
            {
                return 2;
            }
        };
        $work = $this->makeWork();
        $this->makeProduced($work, $this->received, 150);

        $counters = $service->counters($this->order, $this->process, $this->station);

        $this->assertSame(200, $counters['received']);
        $this->assertSame(150, $counters['produced']);
        $this->assertSame($this->received->id, $counters['current']);
    }

    public function test_the_resources_expose_produced_at_the_top_level_with_the_same_shape(): void
    {
        $work = $this->makeWork(['standard' => $this->standard()]);
        $this->makeProduced($work, $this->received, 40);
        $empty = $this->makeWork();

        $this->assertSame([$this->received->id => 40], $work->fresh()->producedMap());
        $this->assertNull($empty->fresh()->producedMap());
        $this->assertSame([$this->received->id => 40], $work->fresh()->withProduced()['produced']);
        $this->assertArrayNotHasKey('produced_quantities', $work->fresh()->load('produced_quantities')->withProduced());

        $reader = $this->makeUser(['productivity.find', 'productivity.productivity_details.all']);
        $reader->processes()->sync([$this->process->id]);
        $this->actingAs($reader, 'sanctum');
        $route = Route::getRoutes()->getByAction('App\\Http\\Controllers\\ProductivityDetailController@all');
        $rows = collect($this->getJson('/'.preg_replace('/\{\w+\}/', (string) $this->shift->id, $route->uri()))->assertSuccessful()->json('data.productivity_details'));

        $this->assertEquals([(string) $this->received->id => 40], $rows->firstWhere('id', $work->id)['produced']);
        $this->assertNull($rows->firstWhere('id', $empty->id)['produced']);
    }

    public function test_the_movement_resource_takes_the_units_of_each_destination_from_the_rows(): void
    {
        $work = $this->makeWork();
        $this->makeProduced($work, $this->received, 40);
        $movement = Movement::with(['model', 'production_order_detail', 'movement_details_input' => ['movement_detail_quantities']])->find($this->movement->id);

        $details = ProductivityDetail::with(['model', 'rule', 'stops', 'produced_quantities', 'productivity', 'employees', 'production_order', 'movement_details'])->whereKey($work->id)->get();
        $payload = (new ProductivityDetailMovementResource(['movement' => $movement, 'productivity_details' => $details]))->toArray(request());

        $this->assertSame(40, $payload['productivity_details'][0]['units']);
        $this->assertSame(0, $payload['productivity_details'][0]['other_units']);
        $this->assertSame([$this->received->id => 40], $payload['productivity_details'][0]['produced']);
    }

    public function test_the_standard_comes_only_from_the_frozen_data_and_ignores_the_rule_of_today(): void
    {
        $work = $this->makeWork(['standard' => $this->standard()]);

        $this->assertEqualsWithDelta(0.5, $this->service->standardMinutes($work->fresh(), 1), 1e-9);

        $this->rule->settings = ['capacities' => [['people' => 1, 'time' => 99, 'time_unit' => 'min']]];
        $this->rule->save();

        $this->assertEqualsWithDelta(0.5, $this->service->standardMinutes($work->fresh(), 1), 1e-9);
    }

    public function test_the_factor_is_the_frozen_one_and_not_the_buttons_of_the_sheet_today(): void
    {
        $this->order->technical_sheet->number_of_buttons = 9;
        $this->order->technical_sheet->save();
        $work = $this->makeWork(['standard' => $this->standard(factor: ['mode' => 'buttons', 'value' => 4])]);

        $this->assertEqualsWithDelta(2.0, $this->service->standardMinutes($work->fresh(), 1), 1e-9);
    }

    public function test_correcting_the_employees_uses_the_frozen_capacities(): void
    {
        $work = $this->makeWork(['standard' => $this->standard([
            ['people' => 3, 'time' => 60, 'time_unit' => 'min'],
            ['people' => 4, 'time' => 40, 'time_unit' => 'min'],
        ])]);

        $this->assertEqualsWithDelta(60.0, $this->service->standardMinutes($work->fresh(), 3), 1e-9);
        $this->assertEqualsWithDelta(40.0, $this->service->standardMinutes($work->fresh(), 4), 1e-9);
        // Sin capacidad para esas personas: la primera de la lista (regla pendiente de decisión)
        $this->assertEqualsWithDelta(60.0, $this->service->standardMinutes($work->fresh(), 7), 1e-9);
    }

    public function test_a_work_without_standard_has_no_standard_and_it_is_logged_without_using_the_rule(): void
    {
        $work = $this->makeWork();

        Log::shouldReceive('warning')->once()->withArgs(fn ($message) => str_contains($message, "trabajo {$work->id}") && str_contains($message, 'sin estándar'));

        $this->assertNull($this->service->standardMinutes($work->fresh(), 1));
        $this->assertNull($this->service->standardMinutes($work->fresh(), 2), 'Se anota una sola vez por trabajo');

        $summary = $this->service->summary($work->fresh(), Carbon::parse('2037-06-16 09:01:00'));

        $this->assertNull($summary['standard_minutes']);
        $this->assertNull($summary['efficiency']);
        $this->assertNull($this->service->hourStatus($work->fresh())['standard_minutes']);
    }

    public function test_the_efficiency_comes_from_the_standard_and_changes_nothing_when_the_rule_changes(): void
    {
        $work = $this->makeWork(['standard' => $this->standard([['people' => 1, 'time' => 60, 'time_unit' => 'seg']]), 'produced' => [(string) $this->received->id => 30]]);
        $this->makeProduced($work, $this->received, 30);
        $end = Carbon::parse('2037-06-16 09:00:00');

        $before = $this->service->summary($work->fresh(), $end);

        // 30 unidades × 1 min = 30 min estándar contra 60 min de una persona
        $this->assertEqualsWithDelta(30.0, $before['standard_minutes'], 1e-9);
        $this->assertEqualsWithDelta(50.0, $before['efficiency'], 1e-9);

        $this->rule->settings = ['capacities' => [['people' => 1, 'time' => 5, 'time_unit' => 'seg']]];
        $this->rule->save();

        $this->assertEquals($before, $this->service->summary($work->fresh(), $end));
    }

    public function test_the_lot_station_with_a_frozen_standard_measures_by_people(): void
    {
        $standard = ['measurement' => 'lot', 'capacities' => [['people' => 2, 'time' => 90, 'time_unit' => 'min']], 'factor' => ['mode' => 'none', 'value' => 1]];

        $this->assertEqualsWithDelta(90.0, $this->service->standardMinutesFrom($standard, 2), 1e-9);
        $this->assertSame(['people' => 2, 'time' => 90, 'time_unit' => 'min'], $this->service->capacityFrom($standard['capacities'], false, 2));
        $this->assertNull($this->service->capacityFrom($standard['capacities'], false, 3));
        $this->assertSame(45.0, $this->service->capacityFrom($standard['capacities'], true, 2)['time']);
    }

    public function test_received_quantities_are_not_confused_with_produced_rows_when_reading(): void
    {
        $work = $this->makeWork();
        $this->makeProduced($work, $this->received, 999);

        $details = $this->service->receivedDetails($this->order, $this->process);

        $this->assertSame(100, (int) $details->first()->movement_detail_quantities->sum('quantity'));
        $this->assertSame(0, MovementDetail::whereKey($this->received->id)->first()->movement_detail_quantities->where('size_id', null)->count());
        $this->assertSame(999, (int) MovementDetailQuantity::produced()->where('movement_detail_id', $this->received->id)->sum('quantity'));
    }
}
