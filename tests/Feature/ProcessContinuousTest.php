<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\ProductivityDetail;
use App\Services\ProductivityDetailService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Proceso continuo (`settings.continuous`): la primera referencia de un grupo en el turno inicia con el turno y cada siguiente un
 * segundo después de que el grupo terminó la anterior; programada, no antes de su hora programada; nunca después de ahora.
 * Sale de la configuración, no del nombre del proceso.
 */
class ProcessContinuousTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    private ProductivityDetailService $service;

    private Employee $worker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeLot();
        $this->service = app(ProductivityDetailService::class);
        $this->shift->date = today()->format('Y-m-d');
        $this->shift->start_time = '06:00:00';
        $this->shift->end_time = '23:59:59';
        $this->shift->save();
        $this->worker = $this->employee(['workstation_id' => $this->station->id]);
        Carbon::setTestNow(today()->setTime(11, 5));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function work(string $start, ?string $end, array $employees): ProductivityDetail
    {
        $row = new ProductivityDetail;
        $row->productivity_id = $this->shift->id;
        $row->model_type = $this->station::class;
        $row->model_id = $this->station->id;
        $row->production_order_id = $this->order->id;
        $row->rule_id = $this->rule->id;
        $row->start = today()->format('Y-m-d').' '.$start;
        $row->end = $end ? today()->format('Y-m-d').' '.$end : null;
        $row->settings = ['scanned_at' => today()->format('Y-m-d').' '.$start];
        $row->save();
        $row->employees()->sync($employees);

        return $row;
    }

    public function test_the_process_is_continuous_only_when_its_settings_say_so(): void
    {
        $this->assertFalse($this->service->continuous($this->process));

        $this->process->settings = array_merge((array) $this->process->settings, ['continuous' => true]);
        $this->process->save();

        $this->assertTrue($this->service->continuous($this->process->refresh()));
    }

    private function scheduled(string $start): ProductivityDetail
    {
        $row = new ProductivityDetail;
        $row->productivity_id = $this->shift->id;
        $row->model_type = $this->station::class;
        $row->model_id = $this->station->id;
        $row->production_order_id = $this->order->id;
        $row->rule_id = $this->rule->id;
        $row->start = today()->format('Y-m-d').' '.$start;
        $row->settings = ['scheduled' => ['start' => today()->format('Y-m-d').' '.$start, 'units' => 10, 'minutes' => 30, 'end' => today()->format('Y-m-d').' '.$start]];
        $row->save();
        $row->employees()->sync([$this->worker->id]);

        return $row;
    }

    public function test_a_scheduled_work_after_the_previous_one_starts_at_its_scheduled_time(): void
    {
        $this->work('06:00:00', '07:20:00', [$this->worker->id]);

        $start = $this->service->continuousStart($this->shift, $this->station, collect([$this->worker->id]), $this->scheduled('08:00:00'));

        $this->assertSame('08:00:00', $start->format('H:i:s'));
    }

    public function test_a_scheduled_work_before_the_previous_one_ended_starts_one_second_after_it(): void
    {
        $this->work('06:00:00', '07:20:00', [$this->worker->id]);

        $start = $this->service->continuousStart($this->shift, $this->station, collect([$this->worker->id]), $this->scheduled('07:01:00'));

        $this->assertSame('07:20:01', $start->format('H:i:s'));
    }

    public function test_the_first_scheduled_work_of_the_shift_starts_at_its_scheduled_time(): void
    {
        $start = $this->service->continuousStart($this->shift, $this->station, collect([$this->worker->id]), $this->scheduled('08:00:00'));

        $this->assertSame('08:00:00', $start->format('H:i:s'));
    }

    public function test_a_scheduled_work_never_starts_after_now(): void
    {
        Carbon::setTestNow(today()->setTime(7, 50));

        $start = $this->service->continuousStart($this->shift, $this->station, collect([$this->worker->id]), $this->scheduled('08:00:00'));

        $this->assertSame('07:50:00', $start->format('H:i:s'));
    }

    public function test_the_first_work_of_the_shift_starts_when_the_shift_does(): void
    {
        $start = $this->service->continuousStart($this->shift, $this->station, collect([$this->worker->id]));

        $this->assertSame('06:00:00', $start->format('H:i:s'));
    }

    public function test_the_next_work_starts_one_second_after_the_group_finished_the_previous_one(): void
    {
        $this->work('06:00:00', '07:20:00', [$this->worker->id]);

        $start = $this->service->continuousStart($this->shift, $this->station, collect([$this->worker->id]));

        $this->assertSame('07:20:01', $start->format('H:i:s'));
    }

    public function test_the_work_of_another_group_does_not_move_the_start(): void
    {
        $other = $this->employee(['workstation_id' => $this->station->id]);
        $this->work('06:00:00', '09:00:00', [$other->id]);

        $start = $this->service->continuousStart($this->shift, $this->station, collect([$this->worker->id]));

        $this->assertSame('06:00:00', $start->format('H:i:s'));
    }

    public function test_it_never_starts_after_now(): void
    {
        Carbon::setTestNow(today()->setTime(5, 50));

        $start = $this->service->continuousStart($this->shift, $this->station, collect([$this->worker->id]));

        $this->assertSame('05:50:00', $start->format('H:i:s'));
    }

    public function test_without_a_group_it_follows_the_last_work_of_the_workstation(): void
    {
        $this->work('06:00:00', '08:10:00', [$this->worker->id]);

        $start = $this->service->continuousStart($this->shift, $this->station);

        $this->assertSame('08:10:01', $start->format('H:i:s'));
    }
}
