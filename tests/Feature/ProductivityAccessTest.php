<?php

namespace Tests\Feature;

use App\Models\Operation;
use App\Models\Process;
use App\Models\Subprocess;
use App\Models\User;
use App\Services\ProductivityAccessService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Productividad solo con los procesos que la persona tiene asignados (la misma regla de Movimientos): los listados, el select de
 * procesos y cada ruta de turnos y trabajos. Sin procesos asignados no se ve ni se hace nada, y nadie tiene atajo.
 */
class ProductivityAccessTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    private Process $other_process;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->makeLot();
        $this->station->process()->sync([$this->process->id]);

        $this->other_process = $this->make('Process', ['name' => 'ZTEST PROCESO AJENO', 'description' => 'ZTEST', 'settings' => [
            'subprocesses' => false, 'in_technical_sheet' => true, 'in_production_order' => true, 'color' => null,
            'any_workstation' => false, 'reprocesses' => false, 'holding' => false,
        ]]);
    }

    /**
     * Una persona con los permisos y solo esos procesos asignados.
     *
     * @param  array<int, string>  $permissions
     * @param  array<int, Process>  $processes
     */
    private function person(array $permissions, array $processes): User
    {
        $user = $this->makeUser($permissions);
        $user->processes()->sync(array_map(fn (Process $process) => $process->id, $processes));

        return $user->fresh();
    }

    private function list(User $user, string $type, int $id)
    {
        return $this->actingAs($user, 'sanctum')->getJson('/api/productivity/all?'.http_build_query(['model_type' => $type, 'model_id' => $id]));
    }

    public function test_the_service_maps_a_workstation_to_its_process(): void
    {
        $service = app(ProductivityAccessService::class);

        $this->assertSame([$this->process->id], $service->processesOf(Process::class, $this->process->id));
        $this->assertSame([$this->process->id], $service->processesOf(Subprocess::class, $this->station->id));
        $this->assertSame([], $service->processesOf(Operation::class, 999999999));
        $this->assertFalse($service->allows($this->makeUser([]), [$this->process->id]));
        $this->assertFalse($service->allows($this->person([], [$this->process]), []));
    }

    public function test_the_shift_list_is_only_for_an_assigned_process(): void
    {
        $user = $this->person(['productivity.all'], [$this->process]);

        $this->list($user, Process::class, $this->process->id)->assertOk();
        $this->list($user, Subprocess::class, $this->station->id)->assertOk();
        $this->list($user, Process::class, $this->other_process->id)->assertStatus(422)->assertJsonValidationErrors(['model_id']);
    }

    public function test_a_person_without_processes_gets_nothing(): void
    {
        $user = $this->person(['productivity.all'], []);

        $this->list($user, Process::class, $this->process->id)->assertStatus(422)->assertJsonValidationErrors(['model_id']);
        $this->list($user, Subprocess::class, $this->station->id)->assertStatus(422);
    }

    public function test_the_process_select_can_be_limited_to_the_assigned_ones(): void
    {
        $user = $this->person(['workflow.processes.all'], [$this->process]);

        $mine = $this->actingAs($user, 'sanctum')->getJson('/api/workflow/processes/all?'.http_build_query(['with_trashed' => 0, 'assigned' => 1]))->assertOk()->json('data.processes');
        $all = $this->actingAs($user, 'sanctum')->getJson('/api/workflow/processes/all?'.http_build_query(['with_trashed' => 0]))->assertOk()->json('data.processes');

        $this->assertSame([$this->process->id], array_column($mine, 'id'));
        $this->assertContains($this->other_process->id, array_column($all, 'id'));

        $none = $this->person(['workflow.processes.all'], []);

        $this->assertSame([], $this->actingAs($none, 'sanctum')->getJson('/api/workflow/processes/all?'.http_build_query(['with_trashed' => 0, 'assigned' => 1]))->assertOk()->json('data.processes'));
    }
}
