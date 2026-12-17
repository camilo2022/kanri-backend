<?php

namespace Tests\Feature;

use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\Process;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesTransfers;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * El disponible por talla de un proceso es una sola cuenta (Movement::availableBySize): la usa MovementSaveRequest y la tarjeta de
 * enviar traslado de Blessi.
 */
class MovementSaveAvailableTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesTransfers, MakesUsers;

    private int $origin_id;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeTransfer();
        $this->origin_id = (int) $this->transfer->model_id;

        $entry = $this->make('MovementDetail', ['movement_id' => $this->origin_id, 'model_type' => Movement::class, 'model_id' => $this->transfer->movement_id, 'status' => MovementDetail::APPROVED]);

        foreach ([[1, 30], [2, 40], [3, 10]] as [$n, $quantity]) {
            $this->make('MovementDetailQuantity', ['movement_detail_id' => $entry->id, 'size_id' => $this->sizes[$n]->id, 'quantity' => $quantity]);
        }
    }

    private function body(array $quantities): array
    {
        return [
            'movement_origin_id' => $this->origin_id,
            'origin' => ['production_order_detail_id' => $this->curve->id, 'process' => ['model_type' => Process::class, 'model_id' => $this->origin_process->id]],
            'destination' => ['production_order_detail_id' => $this->curve->id, 'process' => ['model_type' => Process::class, 'model_id' => $this->destination_process->id]],
            'quantities' => collect($quantities)->map(fn ($quantity, $n) => ['size_id' => $this->sizes[$n]->id, 'quantity' => $quantity])->values()->all(),
        ];
    }

    public function test_the_available_by_size_is_received_minus_sent_and_pending(): void
    {
        $available = Movement::find($this->origin_id)->availableBySize();

        $this->assertSame([20, 20, 5], [$available[$this->sizes[1]->id], $available[$this->sizes[2]->id], $available[$this->sizes[3]->id]]);
        $this->assertSame([30, 40, 10], array_values(Movement::find($this->origin_id)->availableBySize($this->transfer->id)->all()));
    }

    public function test_saving_more_than_the_available_in_a_size_is_still_rejected_with_the_available(): void
    {
        $user = $this->makeUser(['movements.save']);
        $user->processes()->sync([$this->origin_process->id]);

        $this->actingAs($user, 'sanctum')->postJson('/api/movements/save', $this->body([1 => 21]))
            ->assertStatus(422)
            ->assertJsonPath('errors', fn ($errors) => str_contains(json_encode($errors), 'Disponible: 20'));

        $this->actingAs($user, 'sanctum')->postJson('/api/movements/save', $this->body([1 => 20, 3 => 5]))->assertOk();
    }
}
