<?php

namespace Tests\Feature\PartialUpdate;

use App\Models\Operation;
use App\Models\Process;
use App\Models\Subprocess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Operaciones: edición enviando solo lo que cambia. Las listas (siguientes, depende de, subprocesos siguientes) se aplican solo
 * si llegan; `[]` las vacía.
 */
class OperationTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private Process $process;

    private Subprocess $sequence;

    private Subprocess $parallel;

    private Subprocess $exit;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        $this->process = $this->make('Process', ['name' => 'ZTEST PROCESO', 'description' => 'ZTEST', 'settings' => ['subprocesses' => true, 'subprocess_flow' => 'sequence', 'in_technical_sheet' => false, 'in_production_order' => false]]);
        $this->sequence = $this->subprocess('ZTEST SUBPROCESO SECUENCIA', 'sequence');
        $this->parallel = $this->subprocess('ZTEST SUBPROCESO PARALELO', 'parallel');
        $this->exit = $this->subprocess('ZTEST SUBPROCESO SALIDA', 'sequence');
    }

    private function subprocess(string $name, string $flow): Subprocess
    {
        $subprocess = $this->make('Subprocess', ['name' => $name, 'description' => 'ZTEST '.$name, 'settings' => ['operations' => true, 'operation_flow' => $flow, 'in_technical_sheet' => false, 'in_production_order' => false]]);
        $subprocess->process()->sync([$this->process->id]);

        return $subprocess;
    }

    private function operation(Subprocess $subprocess, string $name, array $settings = []): Operation
    {
        $operation = $this->make('Operation', ['name' => $name, 'description' => 'ZTEST '.$name, 'settings' => $settings + ['in_technical_sheet' => true, 'in_production_order' => true]]);
        $operation->subprocess()->sync([$subprocess->id]);

        return $operation;
    }

    private function edit(Operation $operation, array $data)
    {
        return $this->putJson($this->updateUri('Operation', $operation), $data);
    }

    private function lists(Operation $operation): array
    {
        return [
            'after_operations' => $operation->after_operations()->pluck('subitems.id')->sort()->values()->all(),
            'before_operations' => $operation->before_operations()->pluck('subitems.id')->sort()->values()->all(),
            'after_subprocesses' => $operation->after_subprocesses()->pluck('subitems.id')->sort()->values()->all(),
        ];
    }

    private function attributes(Operation $operation): array
    {
        $attributes = $operation->fresh()->getAttributes();
        unset($attributes['updated_at']);

        return $attributes;
    }

    private function settings(array $override = []): array
    {
        return $override + ['in_technical_sheet' => true, 'in_production_order' => true, 'color' => null, 'productivity_measurement' => null, 'time_multiplier' => null, 'units_entry' => null, 'schedule_units' => null];
    }

    public function test_name_description_and_settings_change_alone_and_the_chains_stay(): void
    {
        $next = $this->operation($this->sequence, 'ZTEST OPERACION SIGUIENTE');
        $operation = $this->operation($this->sequence, 'ZTEST OPERACION UNO');
        $operation->after_operations()->sync([$next->id]);
        $operation->after_subprocesses()->sync([$this->exit->id]);
        $this->actingAsUpdater('Operation');
        $lists = $this->lists($operation);

        foreach ([['name', 'ZTEST OPERACION DOS'], ['description', 'ZTEST OTRA DESCRIPCION'], ['settings', $this->settings(['in_production_order' => true, 'productivity_measurement' => 'lots'])]] as [$field, $value]) {
            $before = $this->attributes($operation);

            $this->edit($operation, [$field => $value])->assertOk();

            $this->assertSame([$field], array_keys(array_diff_assoc($this->attributes($operation), $before)), "Operación: al enviar solo {$field}");
            $this->assertSame($lists, $this->lists($operation));
        }
    }

    public function test_the_settings_block_keeps_the_system_keys_and_an_absent_block_is_not_touched(): void
    {
        $operation = $this->operation($this->sequence, 'ZTEST OPERACION UNO', ['schema' => ['tablas' => [1]], 'simultaneous_operations' => true]);
        $this->actingAsUpdater('Operation');
        $raw = $operation->fresh()->getRawOriginal('settings');

        $this->edit($operation, ['name' => 'ZTEST OPERACION DOS'])->assertOk();
        $this->assertSame($raw, $operation->fresh()->getRawOriginal('settings'));

        $this->edit($operation, ['settings' => $this->settings(['color' => '#123456'])])->assertOk();
        $settings = json_decode(json_encode($operation->fresh()->settings), true);
        $this->assertSame('#123456', $settings['color']);
        $this->assertSame(['tablas' => [1]], $settings['schema']);
        $this->assertTrue($settings['simultaneous_operations']);
    }

    public function test_each_list_empties_when_sent_empty_and_stays_when_not_sent(): void
    {
        $next = $this->operation($this->sequence, 'ZTEST OPERACION SIGUIENTE');
        $operation = $this->operation($this->sequence, 'ZTEST OPERACION UNO');
        $operation->after_operations()->sync([$next->id]);
        $operation->after_subprocesses()->sync([$this->exit->id]);
        $this->actingAsUpdater('Operation');

        $this->edit($operation, ['name' => 'ZTEST OPERACION DOS'])->assertOk();
        $this->assertSame([$next->id], $this->lists($operation)['after_operations']);
        $this->assertSame([$this->exit->id], $this->lists($operation)['after_subprocesses']);

        $this->edit($operation, ['after_subprocesses' => []])->assertOk();
        $this->assertSame([], $this->lists($operation)['after_subprocesses']);
        $this->assertSame([$next->id], $this->lists($operation)['after_operations']);

        $this->edit($operation, ['after_operations' => []])->assertOk();
        $this->assertSame([], $this->lists($operation)['after_operations']);
        $this->assertSame('ZTEST OPERACION DOS', $operation->fresh()->name);
    }

    public function test_the_dependencies_reconcile_the_other_operations_only_when_sent(): void
    {
        $base = $this->operation($this->parallel, 'ZTEST OPERACION BASE');
        $other = $this->operation($this->parallel, 'ZTEST OPERACION OTRA');
        $operation = $this->operation($this->parallel, 'ZTEST OPERACION UNO');
        $this->actingAsUpdater('Operation');

        $this->edit($operation, ['before_operations' => [$base->id, $other->id]])->assertOk();
        $this->assertSame([$operation->id], $base->after_operations()->pluck('subitems.id')->all());
        $this->assertSame([$operation->id], $other->after_operations()->pluck('subitems.id')->all());

        $this->edit($operation, ['name' => 'ZTEST OPERACION DOS'])->assertOk();
        $this->assertCount(2, $this->lists($operation)['before_operations']);

        $this->edit($operation, ['before_operations' => [$other->id]])->assertOk();
        $this->assertSame([], $base->fresh()->after_operations()->pluck('subitems.id')->all());

        $this->edit($operation, ['before_operations' => []])->assertOk();
        $this->assertSame([], $this->lists($operation)['before_operations']);
        $this->assertSame([], $other->fresh()->after_operations()->pluck('subitems.id')->all());
    }

    public function test_the_chain_rules_are_the_same_as_when_creating(): void
    {
        $a = $this->operation($this->sequence, 'ZTEST OPERACION A');
        $b = $this->operation($this->sequence, 'ZTEST OPERACION B');
        $parallel_a = $this->operation($this->parallel, 'ZTEST OPERACION PA');
        $parallel_b = $this->operation($this->parallel, 'ZTEST OPERACION PB');
        $a->after_operations()->sync([$b->id]);
        $this->actingAsUpdater('Operation');

        $this->edit($b, ['after_operations' => [$a->id]])->assertStatus(422)->assertJsonValidationErrors(['after_operations']);
        $this->edit($a, ['after_operations' => [$a->id]])->assertStatus(422)->assertJsonValidationErrors(['after_operations.0']);
        $this->edit($a, ['after_operations' => [$parallel_a->id]])->assertStatus(422)->assertJsonValidationErrors(['after_operations.0']);
        $this->edit($parallel_a, ['after_operations' => [$parallel_b->id]])->assertStatus(422)->assertJsonValidationErrors(['after_operations']);
        $this->edit($a, ['before_operations' => [$b->id]])->assertStatus(422)->assertJsonValidationErrors(['before_operations']);
        $this->edit($parallel_a, ['before_operations' => [$parallel_a->id]])->assertStatus(422)->assertJsonValidationErrors(['before_operations.0']);
        $this->edit($a, ['after_subprocesses' => [$this->sequence->id]])->assertStatus(422)->assertJsonValidationErrors(['after_subprocesses.0']);
    }

    public function test_the_dependencies_cannot_form_a_cycle(): void
    {
        $x = $this->operation($this->parallel, 'ZTEST OPERACION X');
        $y = $this->operation($this->parallel, 'ZTEST OPERACION Y');
        $x->after_operations()->sync([$y->id]);
        $this->actingAsUpdater('Operation');

        $this->edit($x, ['before_operations' => [$y->id]])->assertStatus(422)->assertJsonValidationErrors(['before_operations']);
    }

    public function test_the_color_is_unique_only_when_settings_arrive_and_the_parent_is_ignored(): void
    {
        $this->operation($this->sequence, 'ZTEST OPERACION OTRA', ['color' => '#ABCDEF']);
        $operation = $this->operation($this->sequence, 'ZTEST OPERACION UNO');
        $this->actingAsUpdater('Operation');

        $this->edit($operation, ['settings' => $this->settings(['color' => '#abcdef'])])->assertStatus(422)->assertJsonValidationErrors(['settings.color']);
        $this->edit($operation, ['name' => 'ZTEST OPERACION DOS', 'subprocess_id' => $this->parallel->id])->assertOk();
        $this->assertSame([$this->sequence->id], $operation->subprocess()->pluck('subitems.id')->all());
    }

    public function test_empty_fields_no_fields_and_unchanged_values_are_reported(): void
    {
        $operation = $this->operation($this->sequence, 'ZTEST OPERACION UNO');
        $next = $this->operation($this->sequence, 'ZTEST OPERACION SIGUIENTE');
        $operation->after_operations()->sync([$next->id]);
        $this->actingAsUpdater('Operation');

        $this->edit($operation, ['name' => ''])->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->edit($operation, ['settings' => []])->assertStatus(422)->assertJsonValidationErrors(['settings']);
        $this->edit($operation, [])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->edit($operation, [
            'name' => ' ZTEST OPERACION UNO ',
            'description' => $operation->description,
            'settings' => $this->settings(),
            'after_operations' => [$next->id],
            'before_operations' => [],
            'after_subprocesses' => [],
        ])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
    }

    public function test_the_full_body_the_screen_used_to_send_still_works_and_the_audit_shows_only_what_changed(): void
    {
        $operation = $this->operation($this->sequence, 'ZTEST OPERACION UNO');
        $next = $this->operation($this->sequence, 'ZTEST OPERACION SIGUIENTE');
        $this->actingAsUpdater('Operation');

        $this->edit($operation, [
            'subprocess_id' => $this->sequence->id,
            'name' => 'ZTEST OPERACION UNO',
            'description' => $operation->description,
            'after_operations' => [$next->id],
            'after_subprocesses' => [],
            'settings' => $this->settings(),
        ])->assertOk();

        $this->assertSame([$next->id], $this->lists($operation)['after_operations']);
    }

    public function test_the_audit_only_records_the_field_that_changed(): void
    {
        $operation = $this->operation($this->sequence, 'ZTEST OPERACION UNO');
        $this->actingAsUpdater('Operation');

        $this->edit($operation, ['name' => 'ZTEST OPERACION DOS'])->assertOk();

        $audit = $operation->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertSame(['name'], array_keys($audit->new_values));
    }
}
