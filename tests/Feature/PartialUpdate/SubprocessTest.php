<?php

namespace Tests\Feature\PartialUpdate;

use App\Models\Process;
use App\Models\Subprocess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Subprocesos: edición enviando solo lo que cambia. `settings` es un bloque (conserva schema); la lista de siguientes solo se
 * aplica si llega y `[]` la vacía. Las condiciones de tono (dentro de settings) y los siguientes se revisan juntos, con lo que
 * quedaría.
 */
class SubprocessTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private Process $process;

    private Process $parallel_process;

    private Subprocess $first;

    private Subprocess $second;

    private Subprocess $third;

    private int $tone;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        $this->process = $this->process('ZTEST PROCESO SECUENCIA', 'sequence');
        $this->parallel_process = $this->process('ZTEST PROCESO PARALELO', 'parallel');
        $this->first = $this->subprocess($this->process, 'ZTEST SUBPROCESO PRIMERO');
        $this->second = $this->subprocess($this->process, 'ZTEST SUBPROCESO SEGUNDO');
        $this->third = $this->subprocess($this->process, 'ZTEST SUBPROCESO TERCERO');
        $this->tone = $this->make('WashTone', ['name' => 'ZTEST TONO', 'description' => 'ZTEST', 'settings' => ['code' => '97531']])->id;
    }

    private function process(string $name, string $flow): Process
    {
        return $this->make('Process', ['name' => $name, 'description' => 'ZTEST', 'settings' => ['subprocesses' => true, 'subprocess_flow' => $flow, 'in_technical_sheet' => false, 'in_production_order' => false]]);
    }

    private function subprocess(Process $process, string $name, array $settings = []): Subprocess
    {
        $subprocess = $this->make('Subprocess', ['name' => $name, 'description' => 'ZTEST '.$name, 'settings' => $settings + ['operations' => false, 'in_technical_sheet' => true, 'in_production_order' => true]]);
        $subprocess->process()->sync([$process->id]);

        return $subprocess;
    }

    private function settings(array $override = []): array
    {
        return $override + ['operations' => false, 'in_technical_sheet' => true, 'in_production_order' => true, 'color' => null, 'productivity_measurement' => null, 'time_multiplier' => null, 'units_entry' => null, 'schedule_units' => null];
    }

    private function edit(Subprocess $subprocess, array $data)
    {
        return $this->putJson($this->updateUri('Subprocess', $subprocess), $data);
    }

    private function next(Subprocess $subprocess): array
    {
        return $subprocess->after_subprocesses()->pluck('subitems.id')->sort()->values()->all();
    }

    private function attributes(Subprocess $subprocess): array
    {
        $attributes = $subprocess->fresh()->getAttributes();
        unset($attributes['updated_at']);

        return $attributes;
    }

    public function test_name_description_and_settings_change_alone_and_the_next_ones_stay(): void
    {
        $this->first->after_subprocesses()->sync([$this->second->id]);
        $this->actingAsUpdater('Subprocess');

        foreach ([['name', 'ZTEST SUBPROCESO NUEVO'], ['description', 'ZTEST OTRA DESCRIPCION'], ['settings', $this->settings(['in_production_order' => true, 'productivity_measurement' => 'lots'])]] as [$field, $value]) {
            $before = $this->attributes($this->first);

            $this->edit($this->first, [$field => $value])->assertSuccessful();

            $this->assertSame([$field], array_keys(array_diff_assoc($this->attributes($this->first), $before)), "Subproceso: al enviar solo {$field}");
            $this->assertSame([$this->second->id], $this->next($this->first));
        }
    }

    public function test_the_settings_block_keeps_the_system_keys_and_an_absent_block_is_not_touched(): void
    {
        $subprocess = $this->subprocess($this->process, 'ZTEST SUBPROCESO CON SCHEMA', ['schema' => ['tablas' => [2]], 'simultaneous_operations' => true]);
        $this->actingAsUpdater('Subprocess');
        $raw = $subprocess->fresh()->getRawOriginal('settings');

        $this->edit($subprocess, ['name' => 'ZTEST SUBPROCESO RENOMBRADO'])->assertSuccessful();
        $this->assertSame($raw, $subprocess->fresh()->getRawOriginal('settings'));

        $this->edit($subprocess, ['settings' => $this->settings(['color' => '#654321'])])->assertSuccessful();
        $settings = json_decode(json_encode($subprocess->fresh()->settings), true);
        $this->assertSame('#654321', $settings['color']);
        $this->assertSame(['tablas' => [2]], $settings['schema']);
        $this->assertTrue($settings['simultaneous_operations']);
    }

    public function test_the_list_of_next_ones_empties_when_sent_empty_and_stays_when_not_sent(): void
    {
        $this->first->after_subprocesses()->sync([$this->second->id, $this->third->id]);
        $this->actingAsUpdater('Subprocess');

        $this->edit($this->first, ['name' => 'ZTEST SUBPROCESO NUEVO'])->assertSuccessful();
        $this->assertSame([$this->second->id, $this->third->id], $this->next($this->first));

        $this->edit($this->first, ['after_subprocesses' => [$this->second->id]])->assertSuccessful();
        $this->assertSame([$this->second->id], $this->next($this->first));

        $this->edit($this->first, ['after_subprocesses' => []])->assertSuccessful();
        $this->assertSame([], $this->next($this->first));
        $this->assertSame('ZTEST SUBPROCESO NUEVO', $this->first->fresh()->name);
    }

    public function test_the_process_sent_by_the_screen_is_ignored(): void
    {
        $other = $this->process('ZTEST OTRO PROCESO', 'sequence');
        $this->actingAsUpdater('Subprocess');

        $this->edit($this->first, ['name' => 'ZTEST SUBPROCESO NUEVO', 'process_id' => $other->id])->assertSuccessful();
        $this->assertSame([$this->process->id], $this->first->process()->pluck('subitems.id')->all());
    }

    public function test_the_chain_rules_are_the_same_as_when_creating(): void
    {
        $parallel = $this->subprocess($this->parallel_process, 'ZTEST SUBPROCESO PARALELO');
        $foreign = $this->subprocess($this->parallel_process, 'ZTEST SUBPROCESO AJENO');
        $this->first->after_subprocesses()->sync([$this->second->id]);
        $this->actingAsUpdater('Subprocess');

        $this->edit($this->first, ['after_subprocesses' => [$this->first->id]])->assertStatus(422)->assertJsonValidationErrors(['after_subprocesses.0']);
        $this->edit($this->first, ['after_subprocesses' => [$foreign->id]])->assertStatus(422)->assertJsonValidationErrors(['after_subprocesses.0']);
        $this->edit($parallel, ['after_subprocesses' => [$foreign->id]])->assertStatus(422)->assertJsonValidationErrors(['after_subprocesses']);
        $this->edit($this->second, ['after_subprocesses' => [$this->first->id]])->assertStatus(422)->assertJsonValidationErrors(['after_subprocesses']);
        $this->assertSame([$this->second->id], $this->next($this->first));
    }

    public function test_conditions_are_checked_against_the_next_ones_that_would_remain(): void
    {
        $this->first->after_subprocesses()->sync([$this->second->id]);
        $this->actingAsUpdater('Subprocess');
        $condition = [$this->second->id => ['wash_tone_ids' => [$this->tone]]];

        // Condiciones sin lista: se comparan con los siguientes guardados
        $this->edit($this->first, ['settings' => $this->settings(['next_conditions' => [$this->third->id => ['wash_tone_ids' => [$this->tone]]]])])
            ->assertStatus(422)->assertJsonValidationErrors(['settings.next_conditions']);
        $this->edit($this->first, ['settings' => $this->settings(['next_conditions' => [$this->second->id => ['except' => true]]])])
            ->assertStatus(422)->assertJsonValidationErrors(['settings.next_conditions']);
        $this->edit($this->first, ['settings' => $this->settings(['next_conditions' => $condition])])->assertSuccessful();

        // Lista sin condiciones: las condiciones guardadas no pueden quedar apuntando a un subproceso que ya no está
        $this->edit($this->first, ['after_subprocesses' => [$this->third->id]])->assertStatus(422)->assertJsonValidationErrors(['settings.next_conditions']);
        $this->assertSame([$this->second->id], $this->next($this->first));

        $this->edit($this->first, ['after_subprocesses' => [$this->third->id], 'settings' => $this->settings(['next_conditions' => [$this->third->id => ['wash_tone_ids' => [$this->tone]]]])])->assertSuccessful();
        $this->assertSame([$this->third->id], $this->next($this->first));
    }

    public function test_changing_only_the_conditions_still_validates_the_chain_with_the_stored_next_ones(): void
    {
        $this->first->after_subprocesses()->sync([$this->second->id]);
        $this->actingAsUpdater('Subprocess');

        // Un regreso solo puede volver a un paso anterior: el segundo no está antes del primero
        $this->edit($this->first, ['settings' => $this->settings(['next_conditions' => [$this->second->id => ['returns' => true]]])])
            ->assertStatus(422)->assertJsonValidationErrors(['after_subprocesses']);

        $this->second->after_subprocesses()->sync([$this->first->id]);
        $this->edit($this->second, ['settings' => $this->settings(['next_conditions' => [$this->first->id => ['returns' => true]]])])->assertSuccessful();
    }

    public function test_the_color_is_unique_only_when_settings_arrive(): void
    {
        $this->subprocess($this->process, 'ZTEST SUBPROCESO CON COLOR', ['color' => '#ABCDEF']);
        $this->actingAsUpdater('Subprocess');

        $this->edit($this->first, ['settings' => $this->settings(['color' => '#abcdef'])])->assertStatus(422)->assertJsonValidationErrors(['settings.color']);
        $this->edit($this->first, ['name' => 'ZTEST SUBPROCESO NUEVO'])->assertSuccessful();
    }

    public function test_empty_fields_no_fields_and_unchanged_values_are_reported(): void
    {
        $this->first->after_subprocesses()->sync([$this->second->id]);
        $this->actingAsUpdater('Subprocess');

        $this->edit($this->first, ['name' => ''])->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->edit($this->first, ['settings' => []])->assertStatus(422)->assertJsonValidationErrors(['settings']);
        $this->edit($this->first, [])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->edit($this->first, ['name' => ' ZTEST SUBPROCESO PRIMERO ', 'description' => $this->first->description, 'settings' => $this->settings(), 'after_subprocesses' => [$this->second->id]])
            ->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
    }

    public function test_the_full_body_the_screen_used_to_send_still_works_and_the_audit_shows_only_what_changed(): void
    {
        $this->actingAsUpdater('Subprocess');

        $this->edit($this->first, [
            'process_id' => $this->process->id,
            'name' => 'ZTEST SUBPROCESO PRIMERO',
            'description' => $this->first->description,
            'after_subprocesses' => [$this->second->id],
            'settings' => $this->settings(['only_after_previous' => false, 'next_conditions' => []]),
        ])->assertSuccessful();

        $this->assertSame([$this->second->id], $this->next($this->first));

        $this->edit($this->third, ['name' => 'ZTEST SUBPROCESO TERCERO DOS'])->assertSuccessful();
        $audit = $this->third->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertSame(['name'], array_keys($audit->new_values));
    }

    public function test_editing_responds_200(): void
    {
        $this->actingAsUpdater('Subprocess');

        $this->edit($this->first, ['name' => 'ZTEST SUBPROCESO CODIGO'])->assertStatus(200);
    }

    public function test_the_operations_mark_cannot_be_removed_while_there_are_active_operations(): void
    {
        $subprocess = $this->subprocess($this->process, 'ZTEST SUBPROCESO OPERACIONES', ['operations' => true]);
        $operation = $this->make('Operation', ['name' => 'ZTEST OPERACION MARCA', 'description' => 'ZTEST', 'settings' => ['in_technical_sheet' => true, 'in_production_order' => false]]);
        $subprocess->operations()->sync([$operation->id]);
        $this->actingAsUpdater('Subprocess');

        $this->edit($subprocess, ['settings' => $this->settings(['operations' => false])])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['settings.operations' => 'Este subproceso tiene 1 operación activa. Desactívala primero.']);
        $this->assertTrue((bool) $subprocess->fresh()->settings->operations);

        $operation->delete();

        $this->edit($subprocess, ['settings' => $this->settings(['operations' => false])])->assertSuccessful();
        $this->assertFalse((bool) $subprocess->fresh()->settings->operations);
    }
}
