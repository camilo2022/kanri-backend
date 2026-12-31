<?php

namespace Tests\Feature;

use App\Models\MovementDetailQuantity;
use App\Models\Process;
use App\Models\User;
use App\Services\ProductivityDetailService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Casillas del proceso que salen de su configuración, nunca de su nombre: «traslados solo de lo trabajado» (hacia el proceso
 * siguiente no sale más de lo registrado en Productividad, por total y sin talla, menos lo ya trasladado) y «el puesto puede cambiar
 * lo programado» (sin definir se deduce de la medición, como siempre).
 */
class ProcessTransferWorkedOnlyTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    private ProductivityDetailService $service;

    private Process $next;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->makeLot();
        $this->service = app(ProductivityDetailService::class);

        $this->next = $this->make('Process', ['name' => 'ZTEST PROCESO SIGUIENTE', 'description' => 'ZTEST', 'settings' => [
            'subprocesses' => false, 'in_technical_sheet' => true, 'in_production_order' => true, 'color' => null, 'any_workstation' => false, 'reprocesses' => false, 'holding' => false,
        ]]);
        $this->process->after_processes()->sync([$this->next->id]);

        $this->user = $this->makeUser(['movements.save']);
        $this->user->processes()->sync([$this->process->id]);
    }

    private function setting(string $key, mixed $value): void
    {
        $this->process->settings = array_merge((array) $this->process->settings, [$key => $value]);
        $this->process->save();
        $this->process->refresh();
    }

    private function body(int $quantity): array
    {
        $size_id = MovementDetailQuantity::where('movement_detail_id', $this->received->id)->orderBy('id')->value('size_id');

        return [
            'movement_origin_id' => $this->movement->id,
            'origin' => ['production_order_detail_id' => $this->movement->production_order_detail_id, 'process' => ['model_type' => Process::class, 'model_id' => $this->process->id]],
            'destination' => ['production_order_detail_id' => $this->movement->production_order_detail_id, 'process' => ['model_type' => Process::class, 'model_id' => $this->next->id]],
            'quantities' => [['size_id' => $size_id, 'quantity' => $quantity]],
        ];
    }

    private function save(int $quantity)
    {
        return $this->actingAs($this->user, 'sanctum')->postJson('/api/movements/save', $this->body($quantity));
    }

    public function test_without_the_setting_the_transfer_does_not_look_at_productivity(): void
    {
        $this->save(10)->assertOk();
    }

    public function test_with_the_setting_nothing_leaves_until_it_is_worked(): void
    {
        $this->setting('transfer_worked_only', true);

        $this->assertSame(0, $this->service->workedUnits($this->order, $this->process));
        $this->save(10)
            ->assertStatus(422)
            ->assertJsonPath('errors', fn ($errors) => str_contains(json_encode($errors, JSON_UNESCAPED_UNICODE), 'puedes trasladar hasta 0'));
    }

    public function test_only_what_was_worked_can_leave_and_what_already_left_is_discounted(): void
    {
        $this->setting('transfer_worked_only', true);
        $work = $this->makeWork();

        foreach (range(1, 3) as $n) {
            $this->service->plus($work, $this->process);
        }

        $this->assertSame(3, app(ProductivityDetailService::class)->workedUnits($this->order, $this->process));
        $this->save(4)->assertStatus(422);
        $this->save(3)->assertOk();
        $this->save(1)
            ->assertStatus(422)
            ->assertJsonPath('errors', fn ($errors) => str_contains(json_encode($errors, JSON_UNESCAPED_UNICODE), 'ya se trasladaron 3'));
    }

    public function test_changing_the_schedule_follows_the_setting_and_falls_back_to_the_measurement(): void
    {
        // Sin definir: lo de siempre, según cómo se programa el puesto
        $this->assertSame($this->service->programmable($this->process, $this->station), $this->service->changesSchedule($this->process, $this->station));

        $this->setting('change_schedule', false);
        $this->assertFalse($this->service->changesSchedule($this->process, $this->station));

        $this->setting('change_schedule', true);
        $this->assertTrue($this->service->changesSchedule($this->process, $this->station));
    }
}
