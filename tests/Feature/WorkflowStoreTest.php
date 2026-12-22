<?php

namespace Tests\Feature;

use App\Models\Operation;
use App\Models\Process;
use App\Models\Subprocess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use ReflectionClass;
use ReflectionMethod;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Crear procesos, subprocesos y operaciones con sus cadenas. Cubre las validaciones del trait ValidatesWorkflowChain para que
 * cambiarlo (la edición parcial le agrega un parámetro opcional) no altere lo que ya hacían las rutas de crear.
 */
class WorkflowStoreTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
    }

    private function post_to(string $entity, array $data)
    {
        $action = 'App\\Http\\Controllers\\'.$entity.'Controller@store';
        $route = collect(Route::getRoutes()->getRoutes())->first(fn ($route) => $route->getActionName() === $action && in_array('POST', $route->methods(), true));
        $request = (new ReflectionMethod($route->getControllerClass(), 'store'))->getParameters()[0]->getType()->getName();
        $permissions = (new ReflectionClass($request))->newInstanceWithoutConstructor()->permissions();

        $this->actingAs($this->makeUser($permissions), 'sanctum');

        return $this->postJson('/'.$route->uri(), $data);
    }

    private function process(string $name, string $flow = 'sequence'): Process
    {
        return $this->make('Process', ['name' => $name, 'description' => $name, 'settings' => ['subprocesses' => true, 'subprocess_flow' => $flow, 'in_technical_sheet' => false, 'in_production_order' => false]]);
    }

    private function subprocess(Process $process, string $name, string $flow = 'sequence'): Subprocess
    {
        $subprocess = $this->make('Subprocess', ['name' => $name, 'description' => $name, 'settings' => ['operations' => true, 'operation_flow' => $flow, 'in_technical_sheet' => false, 'in_production_order' => false]]);
        $subprocess->process()->sync([$process->id]);

        return $subprocess;
    }

    private function operation(Subprocess $subprocess, string $name): Operation
    {
        $operation = $this->make('Operation', ['name' => $name, 'description' => $name, 'settings' => ['in_technical_sheet' => false, 'in_production_order' => false]]);
        $operation->subprocess()->sync([$subprocess->id]);

        return $operation;
    }

    private function processBody(array $override = []): array
    {
        return $override + [
            'name' => 'ZTEST PROCESO NUEVO',
            'description' => 'ZTEST PROCESO NUEVO',
            'after_processes' => [],
            'settings' => ['subprocesses' => false, 'in_technical_sheet' => false, 'in_production_order' => false],
        ];
    }

    private function subprocessBody(Process $process, array $override = []): array
    {
        return $override + [
            'process_id' => $process->id,
            'name' => 'ZTEST SUBPROCESO NUEVO',
            'description' => 'ZTEST SUBPROCESO NUEVO',
            'after_subprocesses' => [],
            'settings' => ['operations' => false, 'in_technical_sheet' => false, 'in_production_order' => false],
        ];
    }

    private function operationBody(Subprocess $subprocess, array $override = []): array
    {
        return $override + [
            'subprocess_id' => $subprocess->id,
            'name' => 'ZTEST OPERACION NUEVA',
            'description' => 'ZTEST OPERACION NUEVA',
            'settings' => ['in_technical_sheet' => false, 'in_production_order' => false],
        ];
    }

    public function test_a_process_is_created_with_its_next_processes(): void
    {
        $previous = $this->process('ZTEST PROCESO PREVIO');

        $this->post_to('Process', $this->processBody(['after_processes' => [$previous->id]]))->assertSuccessful();

        $created = Process::where('name', 'ZTEST PROCESO NUEVO')->first();
        $this->assertNotNull($created);
        $this->assertSame([$previous->id], $created->after_processes()->pluck('subitems.id')->all());
        $this->assertFalse($created->settings->subprocesses);
    }

    public function test_a_process_needs_its_required_fields_and_a_unique_name(): void
    {
        $this->process('ZTEST PROCESO EXISTENTE');

        $this->post_to('Process', $this->processBody(['name' => 'ZTEST PROCESO EXISTENTE']))->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->post_to('Process', $this->processBody(['settings' => ['subprocesses' => false]]))->assertStatus(422)->assertJsonValidationErrors(['settings.in_technical_sheet', 'settings.in_production_order']);
        $this->post_to('Process', $this->processBody(['settings' => ['subprocesses' => true, 'in_technical_sheet' => false, 'in_production_order' => false]]))->assertStatus(422)->assertJsonValidationErrors(['settings.subprocess_flow']);
    }

    public function test_a_subprocess_is_created_with_siblings_as_next_in_a_sequence(): void
    {
        $process = $this->process('ZTEST PROCESO SECUENCIA');
        $sibling = $this->subprocess($process, 'ZTEST SUBPROCESO HERMANO');

        $this->post_to('Subprocess', $this->subprocessBody($process, ['after_subprocesses' => [$sibling->id]]))->assertSuccessful();

        $created = Subprocess::where('name', 'ZTEST SUBPROCESO NUEVO')->first();
        $this->assertSame([$sibling->id], $created->after_subprocesses()->pluck('subitems.id')->all());
        $this->assertSame([$process->id], $created->process()->pluck('subitems.id')->all());
    }

    public function test_the_next_subprocesses_must_be_siblings_in_a_sequence_process(): void
    {
        $sequence = $this->process('ZTEST PROCESO SECUENCIA');
        $other = $this->process('ZTEST OTRO PROCESO');
        $parallel = $this->process('ZTEST PROCESO PARALELO', 'parallel');
        $sibling = $this->subprocess($sequence, 'ZTEST SUBPROCESO HERMANO');
        $foreign = $this->subprocess($other, 'ZTEST SUBPROCESO AJENO');

        $this->post_to('Subprocess', $this->subprocessBody($sequence, ['after_subprocesses' => [$foreign->id]]))->assertStatus(422)->assertJsonValidationErrors(['after_subprocesses.0']);
        $this->post_to('Subprocess', $this->subprocessBody($parallel, ['after_subprocesses' => [$sibling->id]]))->assertStatus(422)->assertJsonValidationErrors(['after_subprocesses']);
        $this->assertNull(Subprocess::where('name', 'ZTEST SUBPROCESO NUEVO')->first());
    }

    public function test_an_operation_is_created_with_next_operations_dependencies_and_exits(): void
    {
        $process = $this->process('ZTEST PROCESO SECUENCIA');
        $subprocess = $this->subprocess($process, 'ZTEST SUBPROCESO UNO');
        $next_subprocess = $this->subprocess($process, 'ZTEST SUBPROCESO DOS');
        $sibling = $this->operation($subprocess, 'ZTEST OPERACION HERMANA');

        $this->post_to('Operation', $this->operationBody($subprocess, ['after_operations' => [$sibling->id], 'after_subprocesses' => [$next_subprocess->id]]))->assertSuccessful();

        $created = Operation::where('name', 'ZTEST OPERACION NUEVA')->first();
        $this->assertSame([$sibling->id], $created->after_operations()->pluck('subitems.id')->all());
        $this->assertSame([$next_subprocess->id], $created->after_subprocesses()->pluck('subitems.id')->all());
    }

    public function test_the_operation_chain_rules_are_the_same_as_before(): void
    {
        $process = $this->process('ZTEST PROCESO SECUENCIA');
        $in_sequence = $this->subprocess($process, 'ZTEST SUBPROCESO SECUENCIA');
        $in_parallel = $this->subprocess($process, 'ZTEST SUBPROCESO PARALELO', 'parallel');
        $sequence_operation = $this->operation($in_sequence, 'ZTEST OPERACION A');
        $parallel_operation = $this->operation($in_parallel, 'ZTEST OPERACION B');
        $outside = $this->operation($in_sequence, 'ZTEST OPERACION C');
        $other_process = $this->process('ZTEST OTRO PROCESO');
        $foreign_subprocess = $this->subprocess($other_process, 'ZTEST SUBPROCESO AJENO');

        // Siguientes: el padre debe estar en secuencia y deben ser hermanas
        $this->post_to('Operation', $this->operationBody($in_parallel, ['after_operations' => [$parallel_operation->id]]))->assertStatus(422)->assertJsonValidationErrors(['after_operations']);
        $this->post_to('Operation', $this->operationBody($in_sequence, ['after_operations' => [$parallel_operation->id]]))->assertStatus(422)->assertJsonValidationErrors(['after_operations.0']);

        // Depende de: solo en paralelo, y de hermanas
        $this->post_to('Operation', $this->operationBody($in_sequence, ['before_operations' => [$sequence_operation->id]]))->assertStatus(422)->assertJsonValidationErrors(['before_operations']);
        $this->post_to('Operation', $this->operationBody($in_parallel, ['before_operations' => [$outside->id]]))->assertStatus(422)->assertJsonValidationErrors(['before_operations.0']);
        $this->post_to('Operation', $this->operationBody($in_parallel, ['before_operations' => [$parallel_operation->id]]))->assertSuccessful();

        // Subprocesos siguientes: del mismo proceso
        $this->post_to('Operation', $this->operationBody($in_sequence, ['name' => 'ZTEST OPERACION D', 'description' => 'ZTEST OPERACION D', 'after_subprocesses' => [$foreign_subprocess->id]]))->assertStatus(422)->assertJsonValidationErrors(['after_subprocesses.0']);
    }

    public function test_a_subprocess_chain_cannot_form_a_cycle_when_created_through_an_edit_of_the_next_one(): void
    {
        $process = $this->process('ZTEST PROCESO SECUENCIA');
        $first = $this->subprocess($process, 'ZTEST SUBPROCESO PRIMERO');
        $second = $this->subprocess($process, 'ZTEST SUBPROCESO SEGUNDO');
        $first->after_subprocesses()->sync([$second->id]);

        $this->actingAsUpdater('Subprocess');
        $body = ['process_id' => $process->id, 'name' => $second->name, 'description' => 'ZTEST', 'after_subprocesses' => [$first->id], 'settings' => ['operations' => true, 'operation_flow' => 'sequence', 'in_technical_sheet' => false, 'in_production_order' => false]];

        $this->putJson($this->updateUri('Subprocess', $second), $body)->assertStatus(422)->assertJsonValidationErrors(['after_subprocesses']);
    }
}
