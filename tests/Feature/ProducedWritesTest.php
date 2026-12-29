<?php

namespace Tests\Feature;

use App\Models\MovementDetailQuantity;
use App\Models\ProductivityDetail;
use App\Models\ProductivityDetailModel;
use App\Services\ProductivityDetailService;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use ReflectionMethod;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Escritura doble del producido: el +1, el −1 y el total al finalizar escriben en `settings.produced` (como siempre) y en
 * las filas sin talla de movement_detail_quantities, una por trabajo + traslado recibido.
 */
class ProducedWritesTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    private ProductivityDetailService $service;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        $this->makeLot();
        $this->service = app(ProductivityDetailService::class);
    }

    private function rows(ProductivityDetail $work)
    {
        return MovementDetailQuantity::produced()
            ->whereIn('id', ProductivityDetailModel::where('productivity_detail_id', $work->id)->where('model_type', MovementDetailQuantity::class)->pluck('model_id'))
            ->get();
    }

    private function assertNoProducedInSettings(ProductivityDetail $work): void
    {
        $this->assertObjectNotHasProperty('produced', $work->fresh()->settings);
        $this->assertObjectNotHasProperty('produced', $work->settings);
    }

    private function addRows(ProductivityDetail $work, int $movement_detail_id, int $units): void
    {
        $method = new ReflectionMethod($this->service, 'addProducedRows');
        $method->invoke($this->service, $work, $movement_detail_id, $units);
    }

    public function test_plus_writes_one_row_with_its_link_and_nothing_in_settings(): void
    {
        $work = $this->makeWork();

        $this->service->plus($work, $this->process);

        $this->assertNoProducedInSettings($work);
        $this->assertCount(1, $work->fresh()->settings->units_at);
        $rows = $this->rows($work);
        $this->assertCount(1, $rows);
        $this->assertSame($this->received->id, $rows[0]->movement_detail_id);
        $this->assertNull($rows[0]->size_id);
        $this->assertSame(1, (int) $rows[0]->quantity);
        $this->assertSame(1, ProductivityDetailModel::where('productivity_detail_id', $work->id)->where('model_type', MovementDetailQuantity::class)->count());
    }

    public function test_several_plus_add_up_in_a_single_row(): void
    {
        $work = $this->makeWork();

        foreach (range(1, 5) as $ignored) {
            $this->service->plus($work, $this->process);
        }

        $this->assertNoProducedInSettings($work);
        $this->assertCount(1, $this->rows($work));
        $this->assertSame(5, (int) $this->rows($work)[0]->quantity);
    }

    public function test_plus_never_goes_over_the_lot_even_without_the_request(): void
    {
        $work = $this->makeWork();
        $other = $this->makeWork();
        $this->addRows($work, $this->received->id, 99);

        $this->service->plus($work, $this->process);

        foreach ([$work, $other] as $late) {
            try {
                $this->service->plus($late, $this->process);
                $this->fail('La unidad 101 no se puede sumar');
            } catch (DomainException $e) {
                $this->assertSame('El lote ya está completo: no quedan unidades por hacer.', $e->getMessage());
            }
        }

        $this->assertSame(100, (int) $this->rows($work)->sum('quantity') + (int) $this->rows($other)->sum('quantity'));
    }

    public function test_minus_takes_one_from_this_works_row_and_keeps_the_row_at_zero(): void
    {
        $work = $this->makeWork();
        $other = $this->makeWork();
        $this->service->plus($other, $this->process);
        $this->service->plus($work, $this->process);
        $this->service->plus($work, $this->process);

        $this->service->minus($work, $this->process);

        $this->assertSame(1, (int) $this->rows($work)[0]->quantity);
        $this->assertSame(1, (int) $this->rows($other)[0]->quantity);

        $this->service->minus($work, $this->process);

        $this->assertNoProducedInSettings($work);
        $this->assertCount(1, $this->rows($work), 'La fila en 0 se conserva');
        $this->assertSame(0, (int) $this->rows($work)[0]->quantity);

        $this->expectException(DomainException::class);
        $this->service->minus($work, $this->process);
    }

    public function test_minus_never_goes_below_zero_in_the_rows(): void
    {
        $work = $this->makeWork();
        $this->service->producedRow($work, $this->received->id);

        $this->addRows($work, $this->received->id, -1);
        $this->assertSame(0, (int) $this->rows($work)[0]->quantity);

        $this->addRows($work, $this->received->id, 3);
        $this->addRows($work, $this->received->id, -5);
        $this->assertSame(0, (int) $this->rows($work)[0]->quantity);

        $this->addRows($work, $this->received->id, 2);
        $this->addRows($work, $this->received->id, -1);
        $this->assertSame(1, (int) $this->rows($work)[0]->quantity);
    }

    public function test_the_first_plus_creates_a_single_row_even_if_it_arrives_twice(): void
    {
        $work = $this->makeWork();

        // Dos primeros toques a la vez: el segundo, ya dentro del candado, encuentra la fila creada por el primero
        $first = $this->service->producedRow($work, $this->received->id);
        $second = $this->service->producedRow($work, $this->received->id);

        $this->assertSame($first->id, $second->id);
        $this->assertCount(1, $this->rows($work));
        $this->assertSame(1, ProductivityDetailModel::where('productivity_detail_id', $work->id)->where('model_type', MovementDetailQuantity::class)->count());

        $this->addRows($work, $this->received->id, 1);
        $this->addRows($work, $this->received->id, 1);

        $this->assertCount(1, $this->rows($work));
        $this->assertSame(2, (int) $this->rows($work)[0]->quantity);
    }

    public function test_the_lock_is_held_while_the_first_row_is_created(): void
    {
        $work = $this->makeWork();
        $lock = \Illuminate\Support\Facades\Cache::lock("produced-{$work->id}-{$this->received->id}", 10);
        $this->assertTrue($lock->get());

        // Otro toque llega mientras el primero crea la fila: espera el candado y, sin liberarse, no crea otra fila
        try {
            $this->service->producedRow($work, $this->received->id);
            $this->fail('Debió esperar el candado');
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            $this->assertCount(0, $this->rows($work));
        } finally {
            $lock->release();
        }
    }

    public function test_a_click_never_reads_or_writes_a_leftover_settings_produced(): void
    {
        $work = $this->makeWork(['produced' => [(string) $this->received->id => 7]]);

        $this->service->plus($work, $this->process);

        $this->assertSame(1, (int) $this->rows($work)[0]->quantity, 'El JSON no se lee: la fila empieza en 0');
        $this->assertEquals([(string) $this->received->id => 7], (array) $work->fresh()->settings->produced, 'Solo el comando strip-produced lo quita');
    }

    public function test_two_works_on_the_same_received_detail_have_their_own_rows(): void
    {
        $one = $this->makeWork();
        $two = $this->makeWork();

        $this->service->plus($one, $this->process);
        $this->service->plus($one, $this->process);
        $this->service->plus($two, $this->process);

        $this->assertSame(2, (int) $this->rows($one)[0]->quantity);
        $this->assertSame(1, (int) $this->rows($two)[0]->quantity);
        $this->assertSame(2, MovementDetailQuantity::produced()->where('movement_detail_id', $this->received->id)->count());
        // Lo recibido no cambia
        $this->assertSame(100, (int) $this->received->movement_detail_quantities()->sum('quantity'));
    }

    public function test_the_same_received_detail_in_two_stations_has_a_row_per_work(): void
    {
        $other_station = $this->make('Subprocess', ['name' => 'ZTEST PUESTO LOTE DOS', 'description' => 'ZTEST', 'settings' => [
            'operations' => false, 'in_technical_sheet' => false, 'in_production_order' => false, 'color' => null, 'productivity_measurement' => 'units', 'time_multiplier' => null,
        ]]);
        $other_station->process()->sync([$this->process->id]);

        $one = $this->makeWork();
        $two = $this->make('ProductivityDetail', [
            'productivity_id' => $this->shift->id,
            'model_type' => $other_station::class,
            'model_id' => $other_station->id,
            'production_order_id' => $this->order->id,
            'rule_id' => $this->rule->id,
            'start' => '2037-06-16 09:00:00',
            'settings' => ['scanned_at' => '2037-06-16 09:01:00'],
        ]);

        $this->service->plus($one, $this->process);
        $this->service->plus($two, $this->process);

        $this->assertCount(1, $this->rows($one));
        $this->assertCount(1, $this->rows($two));
        $this->assertNotSame($this->rows($one)[0]->id, $this->rows($two)[0]->id);
        $this->assertSame($this->received->id, $this->rows($one)[0]->movement_detail_id);
        $this->assertSame($this->received->id, $this->rows($two)[0]->movement_detail_id);
    }

    public function test_the_total_at_finish_writes_the_rows(): void
    {
        $work = $this->makeWork();
        $method = new ReflectionMethod($this->service, 'addProducedTotal');

        $method->invoke($this->service, $work, $this->process, 60);

        $this->assertNoProducedInSettings($work);
        $this->assertSame(60, (int) $this->rows($work)[0]->quantity);

        $method->invoke($this->service, $work, $this->process, 30);

        $this->assertSame(90, (int) $this->rows($work)[0]->quantity);
        $this->assertCount(1, $this->rows($work));
    }

    public function test_the_rows_add_up_after_a_mixed_sequence(): void
    {
        $work = $this->makeWork();
        $other = $this->makeWork();

        foreach (range(1, 4) as $ignored) {
            $this->service->plus($work, $this->process);
        }
        $this->service->minus($work, $this->process);
        $this->service->plus($other, $this->process);
        $this->service->plus($work, $this->process);

        $this->assertSame(4, (int) $this->rows($work)[0]->quantity);
        $this->assertSame(1, (int) $this->rows($other)[0]->quantity);
        $this->assertNoProducedInSettings($work);
        $this->assertNoProducedInSettings($other);
    }

    public function test_the_click_keeps_one_audit_of_the_work_and_none_of_the_produced_row(): void
    {
        $work = $this->makeWork();
        $audits_before = \OwenIt\Auditing\Models\Audit::where('auditable_type', ProductivityDetail::class)->where('auditable_id', $work->id)->count();

        $this->service->plus($work, $this->process);

        $this->assertSame($audits_before + 1, \OwenIt\Auditing\Models\Audit::where('auditable_type', ProductivityDetail::class)->where('auditable_id', $work->id)->count());
        $this->assertSame(0, \OwenIt\Auditing\Models\Audit::where('auditable_type', MovementDetailQuantity::class)->whereIn('auditable_id', $this->rows($work)->pluck('id'))->count());
    }
}
