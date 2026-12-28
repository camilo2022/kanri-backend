<?php

namespace Tests\Feature;

use App\Events\WorkstationUpdated;
use App\Models\MovementDetail;
use App\Models\MovementDetailQuantity;
use App\Models\ProductivityDetail;
use App\Models\Subprocess;
use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Tiempo real del puesto de trabajo (PD23): cada acción que cambia lo que ve un puesto avisa por el canal privado de su
 * proceso, después de guardar, con solo ids y por su propia cola. El canal lo abre quien tiene asignado el proceso.
 */
class ProductivityWorkstationEventTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    private User $user;

    private string $token;

    private int $size_id;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->makeLot();
        $this->order->technical_sheet->collection->update(['settings' => ['code' => 'ZT']]);

        MovementDetailQuantity::where('movement_detail_id', $this->received->id)->delete();
        $this->received->forceDelete();
        $this->movement->forceDelete();

        $this->size_id = $this->order->production_order_details_product()->first()->production_order_detail_quantities()->orderBy('id')->first()->size_id;

        $this->token = (string) Str::uuid();
        $this->station->settings = array_merge((array) $this->station->settings, ['uuid' => $this->token]);
        $this->station->save();

        $this->shift->update(['date' => today()->format('Y-m-d'), 'start_time' => '00:00:00', 'end_time' => '23:59:59', 'settings' => ['goal_hour' => 300]]);
        $this->makeRoll();

        $this->user = $this->makeUser(['productivity.workstation', 'productivity.update', 'movements.approve']);
        $this->user->processes()->sync([$this->process->id]);
        $this->actingAs($this->user, 'sanctum');
    }

    public function test_the_actions_of_the_workstation_announce_it_with_ids_only_after_saving(): void
    {
        Event::fake([WorkstationUpdated::class]);
        $worker = $this->employee(['workstation_id' => $this->station->id]);
        $curve = $this->order->production_order_details_product()->first();

        $this->postJson("/api/productivity/details/workstation/{$this->token}/start", ['production_order' => 'no-existe', 'employees' => [$worker->id]])->assertStatus(422);
        Event::assertNotDispatched(WorkstationUpdated::class);

        $this->postJson("/api/productivity/details/workstation/{$this->token}/start", ['production_order' => $this->order->uuid, 'employees' => [$worker->id]])->assertCreated();
        $work = ProductivityDetail::where('production_order_id', $this->order->id)->latest('id')->firstOrFail();

        Event::assertDispatched(WorkstationUpdated::class, function (WorkstationUpdated $event) use ($work) {
            $this->assertSame(ProductivityDetail::QUEUE, $event->broadcastQueue);
            $this->assertSame('workstations', $event->broadcastQueue);
            $this->assertEquals([new PrivateChannel('productivity.process.'.$this->process->id)], $event->broadcastOn());
            $this->assertSame('workstation.updated', $event->broadcastAs());
            $this->assertSame([
                'model_type' => Subprocess::class,
                'model_id' => $this->station->id,
                'production_order_id' => $this->order->id,
                'productivity_detail_id' => $work->id,
            ], $event->broadcastWith());

            return true;
        });

        $finished = $this->postJson("/api/productivity/details/workstation/{$this->token}/finish", [
            'quantities' => [['production_order_detail_id' => $curve->id, 'size_id' => $this->size_id, 'quantity' => 60]],
            'rolls' => [['production_order_detail_id' => $this->order->rolls()->first()->id, 'used' => 10]],
            'lot_complete' => true,
        ])->assertOk();
        Event::assertDispatchedTimes(WorkstationUpdated::class, 2);

        $approve = Route::getRoutes()->getByAction('App\\Http\\Controllers\\MovementController@approve');
        $this->postJson('/'.$approve->uri(), ['movement_detail_id' => $finished->json('data.movement_details.0')])->assertOk();
        $this->assertSame(MovementDetail::APPROVED, MovementDetail::find($finished->json('data.movement_details.0'))->status);

        Event::assertDispatched(WorkstationUpdated::class, fn (WorkstationUpdated $event) => $event->model_id === null
            && $event->process_id === $this->process->id
            && $event->production_order_id === $this->order->id);
        Event::assertDispatchedTimes(WorkstationUpdated::class, 3);
    }

    public function test_only_who_has_the_process_assigned_opens_its_channel(): void
    {
        $channel = collect(Broadcast::getChannels())->get('productivity.process.{process_id}');
        $this->assertNotNull($channel);

        $this->assertTrue($channel($this->user, $this->process->id));
        $this->assertFalse($channel($this->makeUser(['productivity.workstation']), $this->process->id));
    }
}
