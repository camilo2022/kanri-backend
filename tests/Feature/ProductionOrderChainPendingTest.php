<?php

namespace Tests\Feature;

use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\MovementDetailQuantity;
use App\Models\Process;
use App\Models\ProductionOrder;
use App\Services\ProductivityDetailService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Lotes disponibles para programar y trabajar en un proceso (programación en cadena de CORTE, programación de un puesto y lista de
 * la tableta): los que la ficha admite en el proceso, sea cual sea su estado, menos los cancelados y los que ya pasaron por el proceso
 * sin registros en sus puestos (lo migrado): un registro terminado en el proceso mismo, unidades en la trazabilidad (primer proceso)
 * o todo lo recibido ya enviado (los demás). La programación en cadena responde solo lo que usa su selector.
 */
class ProductionOrderChainPendingTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->makeLot();
        $this->makeRoll();
        $this->actingAs($this->makeUser(['technical_sheets.production_orders.all', 'productivity.workstation']), 'sanctum');
    }

    private function listed(): ?array
    {
        $response = $this->getJson('/api/technical_sheets/production_orders/all?'.http_build_query(['process_id' => $this->process->id, 'chain' => 1]))->assertOk();

        return collect($response->json('data.production_orders'))->firstWhere('id', $this->order->id);
    }

    /** ¿El lote se ofrece en el puesto (programación del puesto y lista de la tableta)? */
    private function offered(): bool
    {
        return ProductionOrder::programmableIn($this->process->id, $this->station)->whereKey($this->order->id)->exists();
    }

    private function removeIntake(): void
    {
        MovementDetailQuantity::where('movement_detail_id', $this->received->id)->delete();
        $this->received->forceDelete();
        $this->movement->forceDelete();
    }

    /** Ingreso aprobado del lote en otro proceso; si $from es un movimiento, es un traslado que salió de él. */
    private function intakeElsewhere(int $units, ?Movement $from = null): void
    {
        $other = $this->make('Process', ['name' => 'ZTEST PROCESO SIGUIENTE '.Str::random(4), 'description' => 'ZTEST', 'settings' => ['in_production_order' => true]]);
        $movement = $this->make('Movement', ['model_type' => Process::class, 'model_id' => $other->id, 'production_order_detail_id' => $this->order->production_order_details_product()->first()->id]);
        $intake = $this->make('MovementDetail', ['movement_id' => $movement->id, 'status' => MovementDetail::APPROVED] + ($from ? ['model_type' => Movement::class, 'model_id' => $from->id] : []));
        $this->make('MovementDetailQuantity', ['movement_detail_id' => $intake->id, 'size_id' => $this->order->production_order_details_product()->first()->production_order_detail_quantities()->first()->size_id, 'quantity' => $units]);
    }

    public function test_a_lot_that_has_not_been_worked_is_offered_with_only_what_the_selector_uses(): void
    {
        $this->removeIntake();
        $this->make('ProductionOrderDetail', ['production_order_id' => $this->order->id, 'model_type' => Process::class, 'model_id' => $this->process->id, 'settings' => ['date' => '2037-06-16']]);

        $lot = $this->listed();

        $this->assertNotNull($lot);
        $this->assertEqualsCanonicalizing(['id', 'technical_sheet_id', 'cut', 'technical_sheet', 'planned_date'], array_keys($lot));
        $this->assertSame($this->order->technical_sheet->product->code, $lot['technical_sheet']['product']['code']);
        $this->assertSame('A', $lot['cut']);
        $this->assertSame('2037-06-16', $lot['planned_date']);
        $this->assertTrue($this->offered());
    }

    public function test_the_status_of_the_lot_does_not_matter_unless_it_is_cancelled(): void
    {
        $this->removeIntake();

        $this->order->update(['status' => ProductionOrder::PENDING]);
        $this->assertNotNull($this->listed(), 'un lote Pendiente se programa si la ficha admite el proceso');
        $this->assertTrue($this->offered());

        $this->order->update(['status' => ProductionOrder::CANCELLED]);
        $this->assertNull($this->listed());
        $this->assertFalse($this->offered());
    }

    public function test_a_lot_that_already_went_through_the_first_process_without_its_workstations_is_not_offered(): void
    {
        $this->assertNull($this->listed(), 'con un ingreso aprobado y sin registros en los puestos ya pasó por el proceso');
        $this->assertFalse($this->offered());

        $work = $this->makeWork();
        $this->assertNotNull($this->listed(), 'con un registro en el puesto se revisa como siempre: le falta registrar su curva');
        $this->assertTrue($this->offered());

        $work->forceDelete();
        $this->removeIntake();
        $this->assertNotNull($this->listed());

        $this->intakeElsewhere(10);
        $this->assertNull($this->listed(), 'si la trazabilidad ya lo tiene en otro proceso, por el primero ya pasó');
        $this->assertFalse($this->offered());
    }

    public function test_a_lot_with_a_finished_record_in_the_process_itself_is_not_offered(): void
    {
        $this->removeIntake();
        $this->make('ProductivityDetail', [
            'productivity_id' => $this->shift->id,
            'model_type' => Process::class,
            'model_id' => $this->process->id,
            'production_order_id' => $this->order->id,
            'rule_id' => $this->rule->id,
            'start' => '2037-06-16 08:00:00',
            'end' => '2037-06-16 09:00:00',
            'settings' => ['scanned_at' => '2037-06-16 08:00:00'],
        ]);

        $this->assertNull($this->listed());
        $this->assertFalse($this->offered());
    }

    public function test_in_a_later_process_a_lot_stays_while_it_has_units_there(): void
    {
        $before = $this->make('Process', ['name' => 'ZTEST PROCESO ANTERIOR', 'description' => 'ZTEST', 'settings' => ['in_production_order' => true]]);
        $this->process->before_processes()->sync([$before->id]);

        $this->order->rolls()->get()->each->forceDelete();

        $this->assertTrue($this->offered(), 'recibió 100 y no ha enviado nada; en un proceso posterior los rollos no cuentan');
        $this->assertNull(app(ProductivityDetailService::class)->rollsError($this->order, $this->process->fresh()));

        $this->intakeElsewhere(60, $this->movement);
        $this->assertTrue($this->offered(), 'envió 60 y le quedan 40');

        $this->intakeElsewhere(40, $this->movement);
        $this->assertFalse($this->offered(), 'ya envió todo y nunca se registró en sus puestos: ya pasó por el proceso');

        $this->makeWork();
        $this->assertTrue($this->offered(), 'con un registro en el puesto se revisa como siempre');
    }

    public function test_in_the_first_process_a_lot_without_rolls_is_not_offered(): void
    {
        $this->removeIntake();
        $this->assertNotNull($this->listed());
        $this->assertTrue($this->offered());

        $this->order->rolls()->get()->each->forceDelete();

        $this->assertNull($this->listed(), 'sin rollos asignados no se ofrece para programar en el primer proceso');
        $this->assertFalse($this->offered());
    }

    public function test_a_lot_that_already_went_through_the_process_is_rejected_when_scheduling_scanning_and_starting(): void
    {
        $message = 'Esta referencia ya pasó por ZTEST PROCESO LOTE: no se puede programar ni trabajar ahí.';
        $token = (string) Str::uuid();
        $this->station->settings = array_merge((array) $this->station->settings, ['uuid' => $token]);
        $this->station->save();
        $this->shift->update(['date' => today()->format('Y-m-d'), 'start_time' => '00:00:00', 'end_time' => '23:59:59']);
        $this->process->settings = array_merge((array) $this->process->settings, ['productivity_measurement' => 'lots']);
        $this->process->save();
        $this->order->technical_sheet->collection->update(['settings' => ['code' => 'ZT']]);
        $worker = $this->employee(['workstation_id' => $this->station->id]);
        $user = $this->makeUser(['productivity.workstation', 'productivity.store', 'productivity.productivity_details.store']);
        $user->processes()->sync([$this->process->id]);
        $this->actingAs($user, 'sanctum');

        $this->assertSame($message, app(ProductivityDetailService::class)->workedError($this->order, $this->process));

        $this->postJson("/api/productivity/details/schedule/{$this->shift->id}", ['preview' => true, 'production_orders' => [['id' => $this->order->id, 'removed' => [], 'employees' => []]]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['production_orders.0' => $message]);
        $this->getJson("/api/productivity/details/workstation/{$token}/reference/{$this->order->uuid}")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['production_order' => $message]);
        $this->postJson("/api/productivity/details/workstation/{$token}/start", ['production_order' => $this->order->uuid, 'employees' => [$worker->id]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['production_order' => $message]);

        $this->removeIntake();
        $this->assertNull(app(ProductivityDetailService::class)->workedError($this->order, $this->process));
        $this->postJson("/api/productivity/details/workstation/{$token}/start", ['production_order' => $this->order->uuid, 'employees' => [$worker->id]])->assertCreated();
        $this->assertNull(app(ProductivityDetailService::class)->workedError($this->order, $this->process), 'con un registro en el puesto se revisa como siempre');
    }

    public function test_the_workstation_screen_can_skip_the_list_of_references(): void
    {
        $this->removeIntake();
        $token = (string) Str::uuid();
        $this->station->settings = array_merge((array) $this->station->settings, ['uuid' => $token]);
        $this->station->save();

        $with = $this->getJson("/api/productivity/details/workstation/{$token}")->assertOk();
        $this->assertContains($this->order->uuid, collect($with->json('data.references'))->pluck('uuid')->all());

        $without = $this->getJson("/api/productivity/details/workstation/{$token}?references=0")->assertOk();
        $this->assertSame([], $without->json('data.references'));
        $this->assertSame($with->json('data.workstation.id'), $without->json('data.workstation.id'));
    }

    public function test_the_normal_listing_of_a_process_keeps_its_full_lots_without_the_cancelled_ones(): void
    {
        $normal = fn () => collect($this->getJson('/api/technical_sheets/production_orders/all?'.http_build_query(['process_id' => $this->process->id]))->assertOk()->json('data.production_orders'))->firstWhere('id', $this->order->id);

        $this->assertArrayHasKey('fabric', $normal());

        $this->order->update(['status' => ProductionOrder::CANCELLED]);
        $this->assertNull($normal());
    }
}
