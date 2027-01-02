<?php

namespace Tests\Feature;

use App\Models\ProductivityDetail;
use App\Models\ProductivityDetailModel;
use App\Models\Stop;
use App\Services\ProductivityDetailService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Una parada puede ser de parte de las personas del trabajo (`settings.people`): descuenta solo sus minutos-persona. Sin esa
 * llave para todo el trabajo, como siempre. Donde se cruzan una parcial y una total, manda la total.
 */
class ProductivityStopPeopleTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    private ProductivityDetailService $service;

    private ProductivityDetail $work;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeLot();
        $this->service = app(ProductivityDetailService::class);
        $this->work = $this->makeWork();
        $this->work->employees()->attach([$this->employee()->id, $this->employee()->id]);
    }

    private function stop(string $start, string $end, ?int $people = null): void
    {
        $stop = new ProductivityDetailModel;
        $stop->productivity_detail_id = $this->work->id;
        $stop->model_type = Stop::class;
        $stop->model_id = $this->make('Stop', ['name' => 'ZTEST PARO', 'description' => 'ZTEST PARO', 'settings' => []])->id;
        $stop->settings = ['start' => "2037-06-16 {$start}", 'end' => "2037-06-16 {$end}", 'automatic' => false] + ($people ? ['people' => $people] : []);
        $stop->save();
    }

    private function summary(): array
    {
        return $this->service->summary($this->work->fresh(), Carbon::parse('2037-06-16 09:00:00'));
    }

    public function test_a_stop_of_part_of_the_people_takes_only_their_minutes(): void
    {
        $this->stop('08:00:00', '08:30:00', 1);

        $summary = $this->summary();

        $this->assertSame(2, $summary['people']);
        $this->assertSame('ZTEST PARO', $summary['stops'][0]['name'], 'el nombre sale de la parada relacionada, no de settings');
        $this->assertSame(ProductivityDetailModel::UNPROGRAMMED, $summary['stops'][0]['type'], 'sin tipo con rango de tiempo es no programada');
        $this->assertEqualsWithDelta(30.0, $summary['dead_minutes'], 1e-9);
        $this->assertEqualsWithDelta(90.0, $summary['worked_minutes'], 1e-9);
    }

    public function test_a_stop_without_people_stops_the_whole_work(): void
    {
        $this->stop('08:00:00', '08:30:00');

        $summary = $this->summary();

        $this->assertEqualsWithDelta(60.0, $summary['dead_minutes'], 1e-9);
        $this->assertEqualsWithDelta(60.0, $summary['worked_minutes'], 1e-9);
    }

    public function test_where_a_partial_and_a_whole_stop_cross_the_whole_one_rules(): void
    {
        $this->stop('08:00:00', '08:30:00', 1);
        $this->stop('08:15:00', '08:45:00');

        // 08:00–08:15 una persona (15) + 08:15–08:45 las dos (60)
        $summary = $this->summary();

        $this->assertEqualsWithDelta(75.0, $summary['dead_minutes'], 1e-9);
        $this->assertEqualsWithDelta(45.0, $summary['worked_minutes'], 1e-9);
    }
}
