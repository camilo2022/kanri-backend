<?php

namespace Tests\Feature\PartialUpdate;

use App\Models\Process;
use App\Models\Productivity;
use App\Models\Subprocess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Procesos: edición enviando solo lo que cambia. `settings` es un bloque (conserva schema); `after_processes` solo se aplica si
 * llega y `[]` lo vacía. El candado de campos estructurales (con turnos, trabajos o fichas) y el proceso de inicio de la cadena
 * se revisan con lo que quedaría.
 */
class ProcessTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private Process $start;

    private Process $next;

    private Process $free;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        $this->start = $this->process('ZTEST PROCESO INICIO', $this->settings(['in_production_order' => true, 'productivity_measurement' => 'lots']));
        $this->next = $this->process('ZTEST PROCESO SIGUIENTE', $this->settings(['in_production_order' => true, 'productivity_measurement' => 'lots']));
        $this->free = $this->process('ZTEST PROCESO LIBRE', $this->settings());
        $this->start->after_processes()->sync([$this->next->id]);
    }

    private function settings(array $override = []): array
    {
        return $override + ['subprocesses' => false, 'in_technical_sheet' => true, 'in_production_order' => false, 'color' => null, 'any_workstation' => false, 'reprocesses' => false, 'holding' => false];
    }

    private function process(string $name, array $settings): Process
    {
        return $this->make('Process', ['name' => $name, 'description' => 'ZTEST '.$name, 'settings' => $settings]);
    }

    private function records(Process $process): void
    {
        $shift = new Productivity;
        $shift->model_type = Process::class;
        $shift->model_id = $process->id;
        $shift->date = '2037-06-16';
        $shift->start_time = '08:00';
        $shift->end_time = '17:00';
        $shift->settings = ['goal_hour' => 100];
        $shift->save();
    }

    private function edit(Process $process, array $data)
    {
        return $this->putJson($this->updateUri('Process', $process), $data);
    }

    private function after(Process $process): array
    {
        return $process->after_processes()->pluck('subitems.id')->sort()->values()->all();
    }

    private function attributes(Process $process): array
    {
        $attributes = $process->fresh()->getAttributes();
        unset($attributes['updated_at']);

        return $attributes;
    }

    public function test_name_description_and_settings_change_alone_and_the_next_processes_stay(): void
    {
        $this->free->after_processes()->sync([$this->next->id]);
        $this->actingAsUpdater('Process');

        foreach ([['name', 'ZTEST PROCESO NUEVO'], ['description', 'ZTEST OTRA DESCRIPCION'], ['settings', $this->settings(['color' => '#101010', 'in_technical_sheet' => false])]] as [$field, $value]) {
            $before = $this->attributes($this->free);

            $this->edit($this->free, [$field => $value])->assertSuccessful();

            $this->assertSame([$field], array_keys(array_diff_assoc($this->attributes($this->free), $before)), "Proceso: al enviar solo {$field}");
            $this->assertSame([$this->next->id], $this->after($this->free));
        }
    }

    public function test_the_settings_block_keeps_the_schema_and_an_absent_block_is_not_touched(): void
    {
        $process = $this->process('ZTEST PROCESO CON SCHEMA', $this->settings(['schema' => ['tablas' => [3]]]));
        $this->actingAsUpdater('Process');
        $raw = $process->fresh()->getRawOriginal('settings');

        $this->edit($process, ['name' => 'ZTEST PROCESO RENOMBRADO'])->assertSuccessful();
        $this->assertSame($raw, $process->fresh()->getRawOriginal('settings'));

        $this->edit($process, ['settings' => $this->settings(['color' => '#202020'])])->assertSuccessful();
        $settings = json_decode(json_encode($process->fresh()->settings), true);
        $this->assertSame('#202020', $settings['color']);
        $this->assertSame(['tablas' => [3]], $settings['schema']);
    }

    public function test_the_next_processes_empty_when_sent_empty_and_stay_when_not_sent(): void
    {
        $this->free->after_processes()->sync([$this->next->id]);
        $this->actingAsUpdater('Process');

        $this->edit($this->free, ['name' => 'ZTEST PROCESO NUEVO'])->assertSuccessful();
        $this->assertSame([$this->next->id], $this->after($this->free));

        $this->edit($this->free, ['settings' => $this->settings(['color' => '#303030'])])->assertSuccessful();
        $this->assertSame([$this->next->id], $this->after($this->free));

        $this->edit($this->free, ['after_processes' => []])->assertSuccessful();
        $this->assertSame([], $this->after($this->free));
        $this->assertSame('ZTEST PROCESO NUEVO', $this->free->fresh()->name);
    }

    public function test_the_subprocess_chains_are_cleared_only_when_settings_arrive_and_the_flow_is_no_longer_sequence(): void
    {
        $process = $this->process('ZTEST PROCESO CADENA', $this->settings(['subprocesses' => true, 'subprocess_flow' => 'sequence', 'in_production_order' => true, 'productivity_measurement' => 'lots']));
        $one = $this->make('Subprocess', ['name' => 'ZTEST SUBPROCESO UNO', 'description' => 'ZTEST', 'settings' => ['operations' => false]]);
        $two = $this->make('Subprocess', ['name' => 'ZTEST SUBPROCESO DOS', 'description' => 'ZTEST', 'settings' => ['operations' => false]]);
        $one->process()->sync([$process->id]);
        $two->process()->sync([$process->id]);
        $one->after_subprocesses()->sync([$two->id]);
        $this->actingAsUpdater('Process');

        $this->edit($process, ['name' => 'ZTEST PROCESO CADENA DOS'])->assertSuccessful();
        $this->edit($process, ['after_processes' => []])->assertStatus(422);
        $this->assertSame([$two->id], $one->fresh()->after_subprocesses()->pluck('subitems.id')->all());

        $this->edit($process, ['settings' => $this->settings(['subprocesses' => true, 'subprocess_flow' => 'parallel', 'in_production_order' => true, 'productivity_measurement' => 'lots'])])->assertSuccessful();
        $this->assertSame([], $one->fresh()->after_subprocesses()->pluck('subitems.id')->all());
        $this->assertInstanceOf(Subprocess::class, $two);
    }

    public function test_the_start_of_the_chain_is_checked_when_only_the_next_processes_arrive(): void
    {
        $this->actingAsUpdater('Process');

        // El siguiente quedaría sin antecesor y se volvería otro inicio
        $this->edit($this->start, ['after_processes' => []])->assertStatus(422)->assertJsonValidationErrors(['after_processes']);
        $this->assertSame([$this->next->id], $this->after($this->start));

        // Un proceso fuera de la orden no cambia el inicio
        $this->edit($this->free, ['after_processes' => [$this->next->id]])->assertSuccessful();
    }

    public function test_the_start_of_the_chain_is_checked_when_only_settings_arrive_with_a_new_in_production_order(): void
    {
        $this->actingAsUpdater('Process');

        // El inicio deja de aplicar a la orden: el inicio pasaría a ser otro (con los siguientes guardados)
        $this->edit($this->start, ['settings' => $this->settings(['in_production_order' => false])])->assertStatus(422)->assertJsonValidationErrors(['after_processes']);
        $this->assertTrue($this->start->fresh()->settings->in_production_order);

        // Sin cambiar esa bandera, otros ajustes pasan
        $this->edit($this->start, ['settings' => $this->settings(['in_production_order' => true, 'productivity_measurement' => 'lots', 'color' => '#404040'])])->assertSuccessful();
    }

    public static function protectedKeys(): array
    {
        $keys = ['subprocesses', 'in_production_order', 'any_workstation', 'holding', 'subprocess_flow', 'paragraph', 'productivity_measurement'];

        return array_combine($keys, array_map(fn ($key) => [$key], $keys));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('protectedKeys')]
    public function test_each_structural_field_is_locked_when_the_process_has_records_and_settings_arrive(string $key): void
    {
        $stored = $this->settings([
            'subprocesses' => true, 'subprocess_flow' => 'sequence', 'in_production_order' => true, 'productivity_measurement' => 'lots',
            'paragraph' => 'production_place', 'any_workstation' => false, 'holding' => false,
        ]);
        $process = $this->process('ZTEST PROCESO CON REGISTROS', $stored);
        $this->records($process);
        $this->actingAsUpdater('Process');

        $changed = match ($key) {
            'subprocesses' => ['subprocesses' => false],
            'in_production_order' => ['in_production_order' => false],
            'any_workstation' => ['any_workstation' => true],
            'holding' => ['holding' => true],
            'subprocess_flow' => ['subprocess_flow' => 'parallel'],
            'paragraph' => ['paragraph' => 'otro_lugar'],
            'productivity_measurement' => ['productivity_measurement' => 'units'],
        };

        $this->edit($process, ['settings' => $changed + $stored])->assertStatus(422)->assertJsonValidationErrors(["settings.{$key}"]);
        $this->assertSame($stored['in_production_order'], $process->fresh()->settings->in_production_order);
    }

    public function test_the_lock_lets_the_free_fields_pass_and_only_runs_when_settings_arrive_or_there_are_records(): void
    {
        $stored = $this->settings(['subprocesses' => true, 'subprocess_flow' => 'sequence', 'in_production_order' => true, 'productivity_measurement' => 'lots']);
        $locked = $this->process('ZTEST PROCESO CON REGISTROS', $stored);
        $this->records($locked);
        $open = $this->process('ZTEST PROCESO SIN REGISTROS', $stored);
        $this->start->after_processes()->sync([$this->next->id, $open->id]);
        $this->actingAsUpdater('Process');

        $this->edit($locked, ['name' => 'ZTEST PROCESO CON REGISTROS DOS'])->assertSuccessful();
        $this->edit($locked, ['settings' => ['color' => '#505050', 'in_technical_sheet' => false, 'reprocesses' => true] + $stored])->assertSuccessful();
        $this->edit($open, ['settings' => ['in_production_order' => false, 'productivity_measurement' => null, 'subprocesses' => false, 'subprocess_flow' => null] + $stored])->assertSuccessful();
        $this->assertFalse($open->fresh()->settings->in_production_order);
    }

    public function test_completing_a_value_that_was_never_defined_is_allowed_with_records(): void
    {
        $stored = $this->settings(['in_production_order' => true, 'productivity_measurement' => null]);
        $process = $this->process('ZTEST PROCESO INCOMPLETO', $stored);
        $this->records($process);
        $this->actingAsUpdater('Process');

        $this->edit($process, ['settings' => ['productivity_measurement' => 'units'] + $stored])->assertSuccessful();
        $this->assertSame('units', $process->fresh()->settings->productivity_measurement);
    }

    public function test_the_production_place_is_unique_and_the_color_is_unique_only_when_settings_arrive(): void
    {
        $this->process('ZTEST PROCESO LUGAR', $this->settings(['in_production_order' => true, 'productivity_measurement' => 'lots', 'paragraph' => 'production_place', 'color' => '#ABCDEF']));
        $this->actingAsUpdater('Process');

        $this->edit($this->free, ['settings' => $this->settings(['in_production_order' => false, 'color' => '#abcdef'])])->assertStatus(422)->assertJsonValidationErrors(['settings.color']);
        $this->edit($this->free, ['name' => 'ZTEST PROCESO LIBRE DOS'])->assertSuccessful();

        $other = $this->process('ZTEST PROCESO OTRO LUGAR', $this->settings(['in_production_order' => true, 'productivity_measurement' => 'lots']));
        $other->after_processes()->sync([$this->next->id]);
        $this->edit($other, ['settings' => $this->settings(['in_production_order' => true, 'productivity_measurement' => 'lots', 'paragraph' => 'production_place'])])
            ->assertStatus(422)->assertJsonValidationErrors(['settings.paragraph']);
    }

    public function test_empty_fields_no_fields_and_unchanged_values_are_reported(): void
    {
        $this->actingAsUpdater('Process');

        $this->edit($this->free, ['name' => ''])->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->edit($this->free, ['settings' => []])->assertStatus(422)->assertJsonValidationErrors(['settings']);
        $this->edit($this->free, [])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->edit($this->start, ['name' => ' ZTEST PROCESO INICIO ', 'description' => $this->start->description, 'settings' => $this->settings(['in_production_order' => true, 'productivity_measurement' => 'lots']), 'after_processes' => [$this->next->id]])
            ->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
    }

    public function test_the_full_body_the_screen_used_to_send_still_works_and_the_audit_shows_only_what_changed(): void
    {
        $this->actingAsUpdater('Process');

        $this->edit($this->free, [
            'name' => 'ZTEST PROCESO LIBRE',
            'description' => 'ZTEST NUEVA',
            'after_processes' => [],
            'settings' => $this->settings(),
        ])->assertSuccessful();

        $this->assertSame('ZTEST NUEVA', $this->free->fresh()->description);

        $this->edit($this->free, ['name' => 'ZTEST PROCESO LIBRE DOS'])->assertSuccessful();
        $audit = $this->free->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertSame(['name'], array_keys($audit->new_values));
    }

    public function test_editing_responds_200(): void
    {
        $this->actingAsUpdater('Process');

        $this->edit($this->free, ['name' => 'ZTEST PROCESO CODIGO'])->assertStatus(200);
    }

    private function chainProcess(): array
    {
        $process = $this->process('ZTEST PROCESO MARCA', $this->settings(['subprocesses' => true, 'subprocess_flow' => 'sequence', 'in_production_order' => true, 'productivity_measurement' => 'lots']));
        $one = $this->make('Subprocess', ['name' => 'ZTEST SUBPROCESO UNO', 'description' => 'ZTEST', 'settings' => ['operations' => false]]);
        $two = $this->make('Subprocess', ['name' => 'ZTEST SUBPROCESO DOS', 'description' => 'ZTEST', 'settings' => ['operations' => false]]);
        $one->process()->sync([$process->id]);
        $two->process()->sync([$process->id]);
        $one->after_subprocesses()->sync([$two->id]);

        return [$process, $one, $two];
    }

    public function test_the_subprocesses_mark_cannot_be_removed_while_there_are_active_subprocesses(): void
    {
        [$process, $one, $two] = $this->chainProcess();
        $this->actingAsUpdater('Process');

        $this->edit($process, ['settings' => $this->settings(['subprocesses' => false, 'in_production_order' => true, 'productivity_measurement' => 'lots'])])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['settings.subprocesses' => 'Este proceso tiene 2 subprocesos activos. Desactívalos primero.']);

        $this->assertTrue((bool) $process->fresh()->settings->subprocesses);
        $this->assertSame([$two->id], $one->fresh()->after_subprocesses()->pluck('subitems.id')->all());

        $two->delete();

        $this->edit($process, ['settings' => $this->settings(['subprocesses' => false, 'in_production_order' => true, 'productivity_measurement' => 'lots'])])
            ->assertJsonValidationErrors(['settings.subprocesses' => 'Este proceso tiene 1 subproceso activo. Desactívalo primero.']);
    }

    public function test_removing_the_subprocesses_mark_without_active_subprocesses_keeps_the_order(): void
    {
        [$process, $one, $two] = $this->chainProcess();
        $one->delete();
        $two->delete();
        $this->actingAsUpdater('Process');

        $this->edit($process, ['settings' => $this->settings(['subprocesses' => false, 'in_production_order' => true, 'productivity_measurement' => 'lots'])])->assertSuccessful();
        $this->assertFalse((bool) $process->fresh()->settings->subprocesses);

        $one->restore();
        $two->restore();
        $this->edit($process, ['settings' => $this->settings(['subprocesses' => true, 'subprocess_flow' => 'sequence', 'in_production_order' => true, 'productivity_measurement' => 'lots'])])->assertSuccessful();

        $this->assertSame([$two->id], $one->fresh()->after_subprocesses()->pluck('subitems.id')->all());
    }

    public function test_changing_to_parallel_still_clears_the_chains(): void
    {
        [$process, $one] = $this->chainProcess();
        $this->actingAsUpdater('Process');

        $this->edit($process, ['settings' => $this->settings(['subprocesses' => true, 'subprocess_flow' => 'parallel', 'in_production_order' => true, 'productivity_measurement' => 'lots'])])->assertSuccessful();
        $this->assertSame([], $one->fresh()->after_subprocesses()->pluck('subitems.id')->all());
    }

    public function test_a_process_already_without_the_mark_but_with_active_subprocesses_can_change_other_data(): void
    {
        [$process] = $this->chainProcess();
        $process->settings = $this->settings(['subprocesses' => false]);
        $process->save();
        $this->actingAsUpdater('Process');

        $this->edit($process, ['settings' => $this->settings(['subprocesses' => false, 'color' => '#A1B2C3'])])->assertSuccessful();
        $this->assertSame('#A1B2C3', $process->fresh()->settings->color);
    }
}
