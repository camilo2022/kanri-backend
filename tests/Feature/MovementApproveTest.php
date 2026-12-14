<?php

namespace Tests\Feature;

use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\Process;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\Support\MakesPeople;
use Tests\Support\MakesTransfers;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Aprobar un traslado con lo mínimo: basta `movement_detail_id`; el origen, el destino y el estado se derivan del traslado real. Sin
 * cantidades se acepta todo lo enviado; las tallas que no se mencionan se aceptan completas y para «no llegó» se manda la talla en 0.
 */
class MovementApproveTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesTransfers, MakesUsers;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->makeTransfer();

        $this->user = $this->makeUser(['movements.approve']);
        $this->user->processes()->sync([$this->destination_process->id]);
        $this->actingAs($this->user, 'sanctum');
    }

    private function approve(array $data)
    {
        $route = Route::getRoutes()->getByAction('App\\Http\\Controllers\\MovementController@approve');

        return $this->postJson('/'.$route->uri(), $data);
    }

    /**
     * @return array<int, int>
     */
    private function accepted(): array
    {
        return $this->transfer->movement_detail_quantities()->orderBy('size_id')->pluck('quantity', 'size_id')->map(fn ($quantity) => (int) $quantity)->all();
    }

    private function state(): array
    {
        $transfer = $this->transfer->fresh();

        return [$transfer->status, $transfer->observation, $this->accepted()];
    }

    private function original(): array
    {
        return [$this->sizes[1]->id => 10, $this->sizes[2]->id => 20, $this->sizes[3]->id => 5];
    }

    public function test_the_movement_detail_alone_approves_everything_that_was_sent(): void
    {
        $this->approve(['movement_detail_id' => $this->transfer->id])->assertOk();

        $this->assertSame([MovementDetail::APPROVED, null, $this->original()], $this->state());
    }

    public function test_the_movement_detail_is_required(): void
    {
        $this->approve([])->assertStatus(422)->assertJsonValidationErrors(['movement_detail_id']);
        $this->approve(['movement_detail_id' => 999999999])->assertStatus(422)->assertJsonValidationErrors(['movement_detail_id']);
    }

    public function test_the_sizes_not_mentioned_are_accepted_complete_and_zero_must_be_explicit(): void
    {
        $this->approve(['movement_detail_id' => $this->transfer->id, 'quantities' => [['size_id' => $this->sizes[1]->id, 'quantity' => 7]], 'observation' => 'LLEGARON 7'])->assertOk();

        $this->assertSame([MovementDetail::APPROVED, 'LLEGARON 7', [$this->sizes[1]->id => 7, $this->sizes[2]->id => 20, $this->sizes[3]->id => 5]], $this->state());
    }

    public function test_a_size_that_did_not_arrive_is_sent_in_zero(): void
    {
        $this->approve(['movement_detail_id' => $this->transfer->id, 'quantities' => [['size_id' => $this->sizes[2]->id, 'quantity' => 0]]])->assertOk();

        $this->assertSame([$this->sizes[1]->id => 10, $this->sizes[2]->id => 0, $this->sizes[3]->id => 5], $this->accepted());
    }

    public function test_more_than_what_was_sent_is_rejected(): void
    {
        $this->approve(['movement_detail_id' => $this->transfer->id, 'quantities' => [['size_id' => $this->sizes[1]->id, 'quantity' => 11]]])->assertStatus(422)->assertJsonValidationErrors(['quantities']);

        $this->assertSame(MovementDetail::PENDING, $this->transfer->fresh()->status);
        $this->assertSame($this->original(), $this->accepted());
    }

    public function test_the_minimal_and_the_full_body_of_the_screen_leave_the_same_state(): void
    {
        $quantities = $this->transfer->movement_detail_quantities()->orderBy('id')->get();
        $full = [
            'movement_origin_id' => $this->transfer->movement_id,
            'movement_detail_id' => $this->transfer->id,
            'origin' => ['production_order_detail_id' => $this->curve->id, 'process' => ['model_type' => Process::class, 'model_id' => $this->origin_process->id]],
            'destination' => ['production_order_detail_id' => $this->curve->id, 'process' => ['model_type' => Process::class, 'model_id' => $this->destination_process->id]],
            'quantities' => $quantities->map(fn ($row) => ['id' => $row->id, 'size_id' => $row->size_id, 'quantity' => $row->size_id === $this->sizes[1]->id ? 7 : $row->quantity])->all(),
            'redistributions' => [],
            'status' => 'Aprobado',
            'observation' => 'LLEGARON 7',
        ];

        $this->approve($full)->assertOk();
        $screen = $this->state();

        MovementDetail::whereKey($this->transfer->id)->update(['status' => MovementDetail::PENDING, 'observation' => null]);
        $this->transfer->movement_detail_quantities()->get()->each(fn ($row) => $row->update(['quantity' => $this->original()[$row->size_id]]));

        $this->approve(['movement_detail_id' => $this->transfer->id, 'quantities' => [['size_id' => $this->sizes[1]->id, 'quantity' => 7]], 'observation' => 'LLEGARON 7'])->assertOk();

        $this->assertSame($screen, $this->state());
    }

    public function test_what_the_client_sends_as_origin_destination_or_status_is_ignored(): void
    {
        $other = $this->make('Process', ['name' => 'ZTEST PROCESO AJENO', 'description' => 'ZTEST', 'settings' => ['subprocesses' => false, 'in_technical_sheet' => true, 'in_production_order' => true, 'color' => null, 'any_workstation' => false, 'reprocesses' => false, 'holding' => false]]);

        $this->approve([
            'movement_detail_id' => $this->transfer->id,
            'movement_origin_id' => 999999999,
            'origin' => ['production_order_detail_id' => 999999999, 'process' => ['model_type' => Process::class, 'model_id' => $other->id]],
            'destination' => ['production_order_detail_id' => 999999999, 'process' => ['model_type' => Process::class, 'model_id' => $other->id]],
            'status' => 'Rechazado',
        ])->assertOk();

        $this->assertSame(MovementDetail::APPROVED, $this->transfer->fresh()->status);
    }

    public function test_a_transfer_that_is_no_longer_pending_answers_under_movement_detail_id(): void
    {
        $this->transfer->update(['status' => MovementDetail::APPROVED]);

        $this->approve(['movement_detail_id' => $this->transfer->id])->assertStatus(422)
            ->assertJsonPath('errors.movement_detail_id.0', 'Solo se pueden aprobar movimientos que estén pendientes.');

        $this->transfer->update(['status' => MovementDetail::DECLINED]);
        $this->approve(['movement_detail_id' => $this->transfer->id])->assertStatus(422)->assertJsonValidationErrors(['movement_detail_id']);
    }

    public function test_the_user_needs_the_process_assigned(): void
    {
        $this->user->processes()->sync([]);

        $this->approve(['movement_detail_id' => $this->transfer->id])->assertStatus(422)->assertJsonValidationErrors(['movement_origin_id']);
        $this->assertSame(MovementDetail::PENDING, $this->transfer->fresh()->status);
    }

    public function test_declining_still_needs_only_the_transfer_and_the_audit_records_the_approval(): void
    {
        $route = Route::getRoutes()->getByAction('App\\Http\\Controllers\\MovementController@decline');
        $this->user->givePermissionTo('movements.decline');

        $this->postJson('/'.$route->uri(), ['movement_detail_id' => $this->transfer->id, 'observation' => 'NO COINCIDE'])->assertOk();
        $this->assertSame(MovementDetail::DECLINED, $this->transfer->fresh()->status);

        MovementDetail::whereKey($this->transfer->id)->update(['status' => MovementDetail::PENDING]);
        $this->approve(['movement_detail_id' => $this->transfer->id])->assertOk();

        $audit = $this->transfer->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertSame(MovementDetail::APPROVED, $audit->new_values['status']);
    }
}
