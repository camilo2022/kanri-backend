<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\MovementDetailQuantity;
use App\Models\Process;
use App\Models\ProductionOrderDetail;
use App\Models\ProductionOrderDetailQuantities;
use App\Models\ProductivityDetail;
use App\Models\Subprocess;
use App\Models\User;
use App\Services\ProductivityDetailService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Curva planeada y lote completo en el puesto que registra la curva (Revisión de Corte): mientras el lote no se dé por completo, o
 * tenga ingresos pendientes, la curva guardada sigue siendo la planeada y de ella sale lo que falta por registrar. Un rechazo reabre
 * el lote; con todo lo pendiente el lote queda completo solo; con menos lo dice quien finaliza; y se puede cerrar sin unidades.
 */
class ProductivityLotCompleteTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    private User $user;

    private Employee $worker;

    private ProductionOrderDetail $curve;

    private ProductionOrderDetail $roll;

    private int $size_id;

    private string $token;

    private ProductivityDetailService $service;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->makeLot();
        $this->service = app(ProductivityDetailService::class);
        $this->order->technical_sheet->collection->update(['settings' => ['code' => 'ZT']]);

        // El lote llega sin ingresos y con una curva planeada de 4 unidades en una talla
        MovementDetailQuantity::where('movement_detail_id', $this->received->id)->delete();
        $this->received->forceDelete();
        $this->movement->forceDelete();

        $this->curve = $this->order->production_order_details_product()->first();
        $quantities = $this->curve->production_order_detail_quantities()->orderBy('id')->get();
        $quantities[0]->update(['quantity' => 4]);
        $quantities[1]->delete();
        $this->size_id = $quantities[0]->size_id;

        $this->token = (string) Str::uuid();
        $this->station->settings = array_merge((array) $this->station->settings, ['uuid' => $this->token]);
        $this->station->save();

        $this->shift->date = today()->format('Y-m-d');
        $this->shift->start_time = '00:00:00';
        $this->shift->end_time = '23:59:59';
        $this->shift->settings = ['goal_hour' => 300];
        $this->shift->save();

        $this->worker = $this->employee(['workstation_id' => $this->station->id]);
        $this->roll = $this->makeRoll();

        $this->user = $this->makeUser(['productivity.workstation', 'movements.approve', 'movements.decline', 'movements.cancel', 'movements.find']);
        $this->user->processes()->sync([$this->process->id]);
        $this->actingAs($this->user, 'sanctum');
    }

    /** El líder programa el lote en el puesto para el turno, con su grupo. */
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
            'settings' => ['scheduled' => ['start' => $start]],
        ]);
        $row->models()->create(['model_type' => Employee::class, 'model_id' => $this->worker->id, 'settings' => []]);

        return $row;
    }

    private function start()
    {
        $this->schedule();

        return $this->postJson("/api/productivity/details/workstation/{$this->token}/start", [
            'production_order' => $this->order->uuid,
            'employees' => [$this->worker->id],
        ]);
    }

    private function finish(int $units, ?bool $lot_complete = null)
    {
        return $this->postJson("/api/productivity/details/workstation/{$this->token}/finish", array_merge(
            ['quantities' => [['production_order_detail_id' => $this->curve->id, 'size_id' => $this->size_id, 'quantity' => $units]]],
            ['rolls' => [['production_order_detail_id' => $this->roll->id, 'used' => 10]]],
            $lot_complete === null ? [] : ['lot_complete' => $lot_complete],
        ));
    }

    /** Programa, inicia por el endpoint del puesto y finaliza; devuelve el ingreso que quedó pendiente. */
    private function register(int $units, ?bool $lot_complete = null): MovementDetail
    {
        $this->start()->assertCreated();
        $movement_details = $this->finish($units, $lot_complete)->assertOk()->json('data.movement_details');

        return MovementDetail::findOrFail($movement_details[0]);
    }

    private function resolve(string $action, MovementDetail $movement_detail): void
    {
        // Un ingreso de productividad ya no se rechaza por la API (solo se aprueba). El rechazo se pone sobre el registro para
        // seguir cubriendo que reabre el lote: es lo que usará la anulación con permiso y motivo
        if ($action === 'decline') {
            $movement_detail->update(['status' => MovementDetail::DECLINED]);

            return;
        }

        $route = Route::getRoutes()->getByAction("App\\Http\\Controllers\\MovementController@{$action}");

        $this->postJson('/'.$route->uri(), ['movement_detail_id' => $movement_detail->id])->assertOk();
    }

    private function stored(): int
    {
        return (int) ProductionOrderDetailQuantities::where('production_order_detail_id', $this->curve->id)->where('size_id', $this->size_id)->value('quantity');
    }

    private function pending(): int
    {
        return (int) collect($this->service->pendingCurve($this->order, $this->station))->sum(fn ($destination) => collect($destination['sizes'])->sum('quantity'));
    }

    private function mark(MovementDetail $movement_detail): mixed
    {
        return ProductivityDetail::find($movement_detail->model_id)->settings->lot_complete ?? null;
    }

    public function test_declining_the_only_intake_keeps_the_planned_curve_and_the_lot_can_be_worked_again(): void
    {
        $intake = $this->register(4);
        $this->assertTrue($this->mark($intake), 'con todo lo pendiente el lote queda completo solo');
        $this->assertSame(0, $this->pending());

        $this->resolve('decline', $intake);

        $this->assertSame(4, $this->stored(), 'la curva planeada no se borra');
        $summary = $this->getJson("/api/productivity/details/movement/{$intake->movement_id}")->assertOk();
        $this->assertSame(0, $summary->json('data.received'), 'el resumen del movimiento no cuenta el ingreso rechazado');
        $this->assertSame([0], collect($summary->json('data.productivity_details'))->pluck('units')->all());
        $this->assertFalse($this->mark($intake), 'el rechazo reabre el lote');
        $this->assertSame(4, $this->pending());
        $this->start()->assertCreated();
    }

    public function test_a_partial_intake_asks_if_the_lot_is_complete_and_leaves_the_rest_pending(): void
    {
        $this->start()->assertCreated();
        $this->finish(2)->assertStatus(422)->assertJsonValidationErrors(['lot_complete']);
        $first = MovementDetail::findOrFail($this->finish(2, false)->assertOk()->json('data.movement_details')[0]);

        $this->resolve('approve', $first);

        $this->assertSame(4, $this->stored(), 'aprobar una parte no pisa la curva planeada');
        $this->assertSame(2, $this->pending());

        $second = $this->register(2);
        $this->assertTrue($this->mark($second));
        $this->assertSame(4, $this->stored(), 'con un ingreso pendiente la curva sigue siendo la planeada');

        $this->resolve('approve', $second);

        $this->assertSame(4, $this->stored());
        $this->assertSame(0, $this->pending());
        $this->start()->assertStatus(422)->assertJsonValidationErrors(['production_order']);
    }

    public function test_declining_the_second_intake_after_approving_the_first_leaves_its_units_pending(): void
    {
        $this->resolve('approve', $this->register(2, false));
        $second = $this->register(2);

        $this->resolve('decline', $second);

        $this->assertSame(4, $this->stored());
        $this->assertSame(2, $this->pending());
        $this->start()->assertCreated();
    }

    public function test_a_decline_reopens_the_lot_and_only_a_later_record_completes_it(): void
    {
        $first = $this->register(2, false);
        $second = $this->register(2);
        $this->assertTrue($this->service->lotComplete($this->order));

        $this->resolve('decline', $first);

        $this->assertFalse($this->service->lotComplete($this->order), 'la marca del registro anterior al rechazo ya no vale');
        $this->assertSame(2, $this->pending());

        $this->resolve('approve', $second);

        $this->assertSame(4, $this->stored(), 'el lote sigue abierto: la curva es la planeada');
        $this->assertSame(2, $this->pending());

        $third = $this->register(2);
        $this->assertTrue($this->service->lotComplete($this->order));
        $this->resolve('approve', $third);

        $this->assertSame(4, $this->stored());
        $this->assertSame(0, $this->pending());
    }

    public function test_answering_that_the_lot_is_complete_with_less_units_recalculates_the_curve(): void
    {
        $intake = $this->register(3, true);
        $this->assertSame(4, $this->stored(), 'con el ingreso pendiente la curva no cambia');

        $this->resolve('approve', $intake);

        $this->assertSame(3, $this->stored(), 'lote completo y sin pendientes: la curva es lo aprobado');
        $this->assertSame(0, $this->pending());
    }

    public function test_the_lot_is_closed_without_units_once_it_has_registered_units(): void
    {
        $this->start()->assertCreated();
        $this->finish(0, true)->assertStatus(422)->assertJsonValidationErrors(['quantities']);
        $first = MovementDetail::findOrFail($this->finish(2, false)->assertOk()->json('data.movement_details')[0]);
        $this->resolve('approve', $first);

        $this->start()->assertCreated();
        $this->finish(0)->assertStatus(422)->assertJsonValidationErrors(['quantities']);
        $this->finish(0, false)->assertStatus(422)->assertJsonValidationErrors(['quantities']);
        $closed = $this->finish(0, true)->assertOk();

        $this->assertSame([], $closed->json('data.movement_details'));
        $this->assertNull($closed->json('data.efficiency'), 'el cierre no cuenta en la eficiencia');
        $this->assertTrue($this->service->lotComplete($this->order));
        $this->assertSame(2, $this->stored(), 'sin ingreso que aprobar, la curva se recalcula al cerrar');
        $this->assertSame(0, $this->pending());

        $closing = ProductivityDetail::where('production_order_id', $this->order->id)->latest('id')->first();
        $this->assertTrue($this->service->closesLot($closing));
        $this->assertFalse($this->service->closesLot(ProductivityDetail::find($first->model_id)));
    }

    public function test_a_size_repeated_in_a_destination_is_rejected_and_nothing_is_created(): void
    {
        $this->start()->assertCreated();
        $row = ['production_order_detail_id' => $this->curve->id, 'size_id' => $this->size_id, 'quantity' => 2];

        $this->postJson("/api/productivity/details/workstation/{$this->token}/finish", ['quantities' => [$row, $row], 'rolls' => [['production_order_detail_id' => $this->roll->id, 'used' => 10]]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['quantities.1.size_id'])
            ->assertJsonMissingValidationErrors(['quantities.0.size_id']);

        $work = ProductivityDetail::where('production_order_id', $this->order->id)->latest('id')->first();
        $this->assertNull($work->end, 'el trabajo sigue en curso');
        $this->assertFalse(MovementDetail::where('model_type', ProductivityDetail::class)->where('model_id', $work->id)->exists());

        $this->finish(4)->assertOk();
    }

    public function test_an_intake_from_productivity_is_only_approved_never_declined_cancelled_or_left_in_zero(): void
    {
        $intake = $this->register(2, false);
        $route = fn (string $action) => '/'.Route::getRoutes()->getByAction("App\\Http\\Controllers\\MovementController@{$action}")->uri();

        $this->postJson($route('decline'), ['movement_detail_id' => $intake->id, 'observation' => 'NO COINCIDE'])
            ->assertStatus(422)
            ->assertJsonPath('errors.movement_detail_id.0', 'Este ingreso viene de productividad: las unidades ya se trabajaron y no se puede rechazar. Apruébalo con las unidades que realmente hay.');
        $this->postJson($route('cancel'), ['movement_detail_id' => $intake->id])->assertStatus(422)->assertJsonValidationErrors(['movement_detail_id']);
        $this->postJson($route('approve'), ['movement_detail_id' => $intake->id, 'quantities' => [['size_id' => $this->size_id, 'quantity' => 0]]])
            ->assertStatus(422)
            ->assertJsonPath('errors.quantities.0', 'Este ingreso viene de productividad: las unidades ya se trabajaron. Debe recibir al menos una unidad.');

        $this->assertSame(MovementDetail::PENDING, $intake->fresh()->status);
        $this->assertSame(2, $this->pending());
    }

    public function test_approving_with_less_units_leaves_the_difference_pending(): void
    {
        $intake = $this->register(3, false);
        $this->assertSame(1, $this->pending());
        $route = '/'.Route::getRoutes()->getByAction('App\\Http\\Controllers\\MovementController@approve')->uri();

        $this->postJson($route, ['movement_detail_id' => $intake->id, 'quantities' => [['size_id' => $this->size_id, 'quantity' => 2]]])->assertOk();

        $this->assertSame(MovementDetail::APPROVED, $intake->fresh()->status);
        $this->assertSame(4, $this->stored(), 'el lote sigue abierto: la curva es la planeada');
        $this->assertSame(2, $this->pending(), 'se contaron 2 de las 3 registradas: quedan 2 de las 4 por registrar');
        $this->start()->assertCreated();
    }

    public function test_a_lot_without_rolls_is_not_started_in_the_first_process(): void
    {
        $this->roll->forceDelete();

        $this->start()
            ->assertStatus(422)
            ->assertJsonPath('errors.production_order.0', 'El lote no tiene rollos asignados: asígnalos en la orden de producción antes de trabajarlo.');
        $this->assertNotNull($this->service->rollsError($this->order, $this->process));

        $this->makeRoll();
        $this->assertNull($this->service->rollsError($this->order->fresh(), $this->process));
        $this->start()->assertCreated();
    }

    public function test_a_lot_whose_records_have_no_mark_is_recalculated_as_before(): void
    {
        $work = $this->makeWork();
        $movement = $this->make('Movement', ['model_type' => Process::class, 'model_id' => $this->process->id, 'production_order_detail_id' => $this->curve->id]);
        $intake = $this->make('MovementDetail', ['movement_id' => $movement->id, 'model_type' => ProductivityDetail::class, 'model_id' => $work->id, 'status' => MovementDetail::PENDING]);
        $this->make('MovementDetailQuantity', ['movement_detail_id' => $intake->id, 'size_id' => $this->size_id, 'quantity' => 3]);

        $intake->update(['status' => MovementDetail::APPROVED]);

        $this->assertSame(3, $this->stored());
        $this->assertSame(Movement::class, $movement::class);
    }
}
