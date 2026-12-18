<?php

namespace Tests\Feature;

use App\Models\Operation;
use App\Models\Process;
use App\Models\Subprocess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Asignar agrega el padre; quitar el último hijo quita también al padre, y quitar uno cuando queda otro lo conserva.
 */
class UserWorkflowRemoveTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private Process $process;

    private Subprocess $first;

    private Subprocess $second;

    private Operation $operation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->process = $this->make('Process', ['name' => 'ZTEST PROC FLUJO', 'description' => 'ZTEST', 'settings' => [
            'subprocesses' => true, 'subprocess_flow' => 'sequence', 'in_technical_sheet' => true, 'in_production_order' => true, 'color' => null,
            'any_workstation' => false, 'reprocesses' => false, 'holding' => false,
        ]]);

        foreach (['first' => 'UNO', 'second' => 'DOS'] as $property => $name) {
            $this->{$property} = $this->make('Subprocess', ['name' => 'ZTEST SUB '.$name, 'description' => 'ZTEST', 'settings' => [
                'operations' => true, 'in_technical_sheet' => false, 'in_production_order' => false, 'color' => null, 'productivity_measurement' => 'units', 'time_multiplier' => null,
            ]]);
            $this->{$property}->process()->sync([$this->process->id]);
        }

        $this->operation = $this->make('Operation', ['name' => 'ZTEST OPE UNO', 'description' => 'ZTEST', 'settings' => [
            'in_technical_sheet' => false, 'in_production_order' => false, 'color' => null, 'productivity_measurement' => 'units', 'time_multiplier' => null,
        ]]);
        $this->operation->subprocess()->sync([$this->first->id]);
    }

    private function send(string $action, $user, string $type, int $id): void
    {
        $this->postJson("/api/users/workflow/{$action}/{$user->id}", ['model_type' => $type, 'model_id' => $id])->assertOk();
    }

    public function test_removing_the_last_subprocess_removes_the_process(): void
    {
        $user = $this->makeUser(['users.workflow.assign', 'users.workflow.remove']);
        $this->actingAs($user, 'sanctum');

        $this->send('assign', $user, Subprocess::class, $this->first->id);
        $this->assertTrue($user->processes()->where('subitems.id', $this->process->id)->exists());

        $this->send('remove', $user, Subprocess::class, $this->first->id);

        $this->assertFalse($user->processes()->where('subitems.id', $this->process->id)->exists());
        $this->assertFalse($user->subprocesses()->where('subitems.id', $this->first->id)->exists());
    }

    public function test_the_process_stays_while_another_subprocess_remains(): void
    {
        $user = $this->makeUser(['users.workflow.assign', 'users.workflow.remove']);
        $this->actingAs($user, 'sanctum');

        $this->send('assign', $user, Subprocess::class, $this->first->id);
        $this->send('assign', $user, Subprocess::class, $this->second->id);
        $this->send('remove', $user, Subprocess::class, $this->first->id);

        $this->assertTrue($user->processes()->where('subitems.id', $this->process->id)->exists());
        $this->assertTrue($user->subprocesses()->where('subitems.id', $this->second->id)->exists());
    }

    public function test_removing_the_last_operation_removes_its_subprocess_and_process(): void
    {
        $user = $this->makeUser(['users.workflow.assign', 'users.workflow.remove']);
        $this->actingAs($user, 'sanctum');

        $this->send('assign', $user, Operation::class, $this->operation->id);
        $this->send('remove', $user, Operation::class, $this->operation->id);

        $this->assertFalse($user->subprocesses()->where('subitems.id', $this->first->id)->exists());
        $this->assertFalse($user->processes()->where('subitems.id', $this->process->id)->exists());
    }
}
