<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\MovementDetailQuantity;
use App\Models\Process;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductivityDetail;
use App\Models\Subprocess;
use App\Models\Supply;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * El puesto puede cambiar lo programado (`settings.change_schedule` del proceso): con el puesto ya programado en el turno,
 * una referencia que el líder no programó se puede escanear/elegir e iniciar donde la casilla lo permite y se rechaza donde
 * no (aquí el puesto del lote de prueba crea los ingresos, así que sin la casilla se deduce que no). También la búsqueda de
 * la lista de turnos (`search`).
 */
class ProductivityChangeScheduleTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    private User $user;

    private Employee $worker;

    private ProductionOrder $other;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->makeLot();
        $this->order->technical_sheet->collection->update(['settings' => ['code' => 'ZT']]);

        // En el primer proceso el lote no ha salido (sin traslado al siguiente): así es como se trabaja ahí
        MovementDetailQuantity::where('movement_detail_id', $this->received->id)->delete();
        $this->received->forceDelete();
        $this->movement->forceDelete();

        $this->token = (string) Str::uuid();
        $this->station->settings = array_merge((array) $this->station->settings, ['uuid' => $this->token]);
        $this->station->save();

        $this->shift->update(['date' => today()->format('Y-m-d'), 'start_time' => '00:00:00', 'end_time' => '23:59:59', 'settings' => ['goal_hour' => 300]]);
        $this->makeRoll();

        $this->worker = $this->employee(['workstation_id' => $this->station->id]);
        $this->other = $this->otherLot();

        $this->user = $this->makeUser(['productivity.workstation', 'productivity.all']);
        $this->user->processes()->sync([$this->process->id]);
        $this->actingAs($this->user, 'sanctum');
    }

    /** Otro lote de la misma ficha (corte B), con curva y rollo y sin salir del primer proceso: listo para trabajarse en el puesto. */
    private function otherLot(): ProductionOrder
    {
        $product = Product::findOrFail($this->order->production_order_details_product()->first()->model_id);
        $sizes = $this->order->production_order_details_product()->first()->production_order_detail_quantities()->orderBy('id')->pluck('size_id');

        $order = $this->make('ProductionOrder', [
            'uuid' => (string) Str::uuid(),
            'technical_sheet_id' => $this->order->technical_sheet_id,
            'consecutive' => 'ZT'.random_int(1000000, 9999999),
            'production_place' => 'BLESS',
            'efficiency' => 85,
            'cut' => 'B',
            'width' => 1.6,
            'pocket_fabric' => false,
            'observation' => 'ZTEST',
            'settings' => [['large' => '4.66', 'quantity' => '8']],
            'status' => ProductionOrder::APPROVED,
        ]);

        $curve = $this->make('ProductionOrderDetail', ['production_order_id' => $order->id, 'model_type' => Product::class, 'model_id' => $product->id, 'destination' => 'NACIONAL']);
        $this->make('ProductionOrderDetailQuantities', ['production_order_detail_id' => $curve->id, 'size_id' => $sizes[0], 'quantity' => 60]);
        $this->make('ProductionOrderDetailQuantities', ['production_order_detail_id' => $curve->id, 'size_id' => $sizes[1], 'quantity' => 40]);

        $roll = Supply::create(['name' => 'ZTEST ROLLO '.Str::upper(Str::random(8)), 'description' => 'ZTEST ROLLO', 'settings' => ['values' => ['meters' => 100]]]);
        $this->make('ProductionOrderDetail', ['production_order_id' => $order->id, 'model_type' => Supply::class, 'model_id' => $roll->id, 'settings' => ['quantity' => 100]]);

        return $order;
    }

    /** El líder programa el primer lote en el puesto para el turno, con su grupo: el puesto queda programado. */
    private function schedule(): ProductivityDetail
    {
        $start = now()->subMinute()->format('Y-m-d H:i:s');

        $row = $this->make('ProductivityDetail', [
            'productivity_id' => $this->shift->id,
            'model_type' => Subprocess::class,
            'model_id' => $this->station->id,
            'production_order_id' => $this->order->id,
            'rule_id' => $this->rule->id,
            'start' => $start,
            'settings' => ['scheduled' => ['start' => $start, 'units' => 50]],
        ]);
        $row->models()->create(['model_type' => Employee::class, 'model_id' => $this->worker->id, 'settings' => []]);

        return $row;
    }

    private function changeSchedule(?bool $value): void
    {
        $this->process->settings = array_merge((array) $this->process->settings, ['change_schedule' => $value]);
        $this->process->save();
    }

    private function reference()
    {
        return $this->getJson("/api/productivity/details/workstation/{$this->token}/reference/{$this->other->uuid}");
    }

    private function start()
    {
        return $this->postJson("/api/productivity/details/workstation/{$this->token}/start", [
            'production_order' => $this->other->uuid,
            'employees' => [$this->worker->id],
        ]);
    }

    public function test_with_the_setting_on_the_workstation_works_a_reference_the_leader_did_not_schedule(): void
    {
        $this->changeSchedule(true);
        $this->schedule();

        $this->reference()->assertOk();
        $this->start()->assertCreated()->assertJsonPath('data.productivity_detail.production_order.id', $this->other->id);
    }

    public function test_with_the_setting_off_only_the_scheduled_references_are_worked(): void
    {
        $this->changeSchedule(false);
        $this->schedule();

        $message = "La referencia no está programada para {$this->station->name} en este turno.";

        $this->reference()->assertStatus(422)->assertJsonPath('errors.production_order.0', $message);
        $this->start()->assertStatus(422)->assertJsonPath('errors.production_order.0', $message);
    }

    public function test_with_the_setting_off_an_unscheduled_workstation_still_works_any_ready_reference(): void
    {
        $this->changeSchedule(false);

        $this->reference()->assertOk();
        $this->start()->assertCreated();
    }

    public function test_the_shift_list_searches_by_date_time_and_status(): void
    {
        $query = fn (string $search) => $this->getJson('/api/productivity/all?'.http_build_query([
            'model_type' => Process::class, 'model_id' => $this->process->id, 'search' => $search,
        ]))->assertOk()->json('data.productivities.*.id');

        $this->assertContains($this->shift->id, $query(today()->format('Y-m-d')));
        $this->assertContains($this->shift->id, $query('00:00'));
        $this->assertContains($this->shift->id, $query('12:00 AM'));
        $this->assertContains($this->shift->id, $query('11:59 PM'));
        $this->assertContains($this->shift->id, $query('EN CURSO'));
        $this->assertNotContains($this->shift->id, $query('TERMINADO'));
        $this->assertNotContains($this->shift->id, $query('POR INICIAR'));
        $this->assertNotContains($this->shift->id, $query('ZZZ SIN TURNO'));
    }
}
