<?php

namespace Tests\Feature;

use App\Models\Operation;
use App\Models\Process;
use App\Models\Productivity;
use App\Models\Subprocess;
use App\Models\User;
use App\Services\ProcessAccessService;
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
        $service = app(ProcessAccessService::class);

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

    private function shiftOf(Process $process, string $date = '2037-06-20'): Productivity
    {
        $shift = new Productivity;
        $shift->model_type = Process::class;
        $shift->model_id = $process->id;
        $shift->date = $date;
        $shift->start_time = '08:00';
        $shift->end_time = '17:00';
        $shift->settings = ['goal_hour' => 300];
        $shift->save();

        return $shift;
    }

    public function test_shift_routes_only_work_on_the_assigned_process(): void
    {
        $mine = $this->shiftOf($this->process);
        $foreign = $this->shiftOf($this->other_process);
        $permissions = ['productivity.find', 'productivity.update', 'productivity.audit'];
        $user = $this->person($permissions, [$this->process]);
        $none = $this->person($permissions, []);

        foreach (['get' => 'find', 'put' => 'update'] as $method => $route) {
            $call = fn (User $actor, Productivity $shift) => $this->actingAs($actor, 'sanctum')->json($method, "/api/productivity/{$route}/{$shift->id}", $method === 'put' ? ['end_time' => '18:00'] : []);

            $call($user, $mine)->assertSuccessful();
            $call($user, $foreign)->assertStatus(422)->assertJsonValidationErrors(['id']);
            $call($none, $mine)->assertStatus(422)->assertJsonValidationErrors(['id']);
        }

        $audit = fn (User $actor, Productivity $shift) => $this->actingAs($actor, 'sanctum')->getJson('/api/productivity/audit/'.$shift->id);

        $audit($user, $mine)->assertSuccessful();
        $audit($user, $foreign)->assertStatus(422)->assertJsonValidationErrors(['id']);
        $audit($none, $mine)->assertStatus(422);
    }

    public function test_creating_a_shift_needs_the_process_assigned(): void
    {
        $body = fn (Process $process) => ['model_type' => Process::class, 'model_id' => $process->id, 'date' => now()->addDays(5)->toDateString(), 'start_time' => '08:00', 'end_time' => '17:00', 'settings' => ['goal_hour' => 300]];
        $user = $this->person(['productivity.store'], [$this->process]);
        $none = $this->person(['productivity.store'], []);

        $this->actingAs($user, 'sanctum')->postJson('/api/productivity/store', $body($this->process))->assertSuccessful();
        $this->actingAs($user, 'sanctum')->postJson('/api/productivity/store', $body($this->other_process))->assertStatus(422)->assertJsonValidationErrors(['model_id']);
        $this->actingAs($none, 'sanctum')->postJson('/api/productivity/store', $body($this->process))->assertStatus(422)->assertJsonValidationErrors(['model_id']);
    }

    public function test_deleting_and_restoring_a_shift_need_the_process_assigned(): void
    {
        $mine = $this->shiftOf($this->process);
        $foreign = $this->shiftOf($this->other_process);
        $user = $this->person(['productivity.delete', 'productivity.restore'], [$this->process]);
        $none = $this->person(['productivity.delete', 'productivity.restore'], []);

        $this->actingAs($none, 'sanctum')->deleteJson('/api/productivity/delete/'.$mine->id)->assertStatus(422)->assertJsonValidationErrors(['id']);
        $this->actingAs($user, 'sanctum')->deleteJson('/api/productivity/delete/'.$foreign->id)->assertStatus(422)->assertJsonValidationErrors(['id']);
        $this->actingAs($user, 'sanctum')->deleteJson('/api/productivity/delete/'.$mine->id)->assertSuccessful();

        $foreign->delete();

        $this->actingAs($none, 'sanctum')->patchJson('/api/productivity/restore/'.$mine->id)->assertStatus(422)->assertJsonValidationErrors(['id']);
        $this->actingAs($user, 'sanctum')->patchJson('/api/productivity/restore/'.$foreign->id)->assertStatus(422)->assertJsonValidationErrors(['id']);
        $this->actingAs($user, 'sanctum')->patchJson('/api/productivity/restore/'.$mine->id)->assertSuccessful();
    }
}
