<?php

namespace Tests\Feature\PartialUpdate;

use App\Models\Operation;
use App\Models\Process;
use App\Models\Rule;
use App\Models\Subprocess;
use App\Models\Trademark;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Reglas y estándares: la edición enviando solo lo que cambia. Una llave de `relations` ausente no se toca; presente con null
 * (o '' o []) se vacía.
 */
class RuleTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private Process $lots_process;

    private Process $units_process;

    private Subprocess $lots_subprocess;

    private Subprocess $units_subprocess;

    private Operation $lots_operation;

    private Trademark $trademark;

    private Trademark $other_trademark;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        $this->lots_process = $this->process('ZTEST PROCESO POR LOTES', 'lots');
        $this->units_process = $this->process('ZTEST PROCESO POR UNIDADES', 'units');
        $this->lots_subprocess = $this->make('Subprocess', ['name' => 'ZTEST SUBPROCESO A', 'description' => 'ZTEST', 'settings' => ['operations' => true]]);
        $this->lots_subprocess->process()->sync([$this->lots_process->id]);
        $this->units_subprocess = $this->make('Subprocess', ['name' => 'ZTEST SUBPROCESO B', 'description' => 'ZTEST', 'settings' => ['operations' => false]]);
        $this->units_subprocess->process()->sync([$this->units_process->id]);
        $this->lots_operation = $this->make('Operation', ['name' => 'ZTEST OPERACION A', 'description' => 'ZTEST', 'settings' => []]);
        $this->lots_operation->subprocess()->sync([$this->lots_subprocess->id]);
        $this->trademark = $this->make('Trademark', ['name' => 'ZTEST MARCA REGLA', 'description' => 'ZTEST', 'settings' => ['code' => 'ZR1']]);
        $this->other_trademark = $this->make('Trademark', ['name' => 'ZTEST MARCA REGLA DOS', 'description' => 'ZTEST', 'settings' => ['code' => 'ZR2']]);
    }

    private function process(string $name, string $measurement): Process
    {
        return $this->make('Process', ['name' => $name, 'description' => 'ZTEST', 'settings' => ['subprocesses' => true, 'productivity_measurement' => $measurement, 'in_technical_sheet' => false, 'in_production_order' => true]]);
    }

    private function rule(array $relations, ?array $capacities = null, string $name = 'ZTEST REGLA UNO'): Rule
    {
        $rule = $this->make('Rule', ['name' => $name, 'description' => null, 'settings' => ['capacities' => $capacities ?? [['people' => 2, 'time' => 60, 'time_unit' => 'min'], ['people' => 4, 'time' => 30, 'time_unit' => 'min']]]]);

        $this->sync($rule, $relations);

        return $rule;
    }

    private function sync(Rule $rule, array $relations): void
    {
        $models = ['process' => Process::class, 'subprocess' => Subprocess::class, 'operation' => Operation::class, 'trademark' => Trademark::class];

        foreach ($relations as $key => $id) {
            $rule->related($models[$key])->sync($id ? [$id] : []);
        }
    }

    private function relationsOf(Rule $rule): array
    {
        return collect(['process' => Process::class, 'subprocess' => Subprocess::class, 'operation' => Operation::class, 'trademark' => Trademark::class])
            ->map(fn ($model) => $rule->related($model)->pluck('id')->first())
            ->filter()
            ->all();
    }

    private function edit(Rule $rule, array $data)
    {
        return $this->putJson($this->updateUri('Rule', $rule), $data);
    }

    private function attributes(Rule $rule): array
    {
        $attributes = $rule->fresh()->getAttributes();
        unset($attributes['updated_at']);

        return $attributes;
    }

    private function lotsRule(): Rule
    {
        return $this->rule(['process' => $this->lots_process->id, 'trademark' => $this->trademark->id]);
    }

    public function test_name_description_and_settings_change_alone_and_the_relations_stay(): void
    {
        $rule = $this->lotsRule();
        $relations = $this->relationsOf($rule);
        $this->actingAsUpdater('Rule');

        foreach ([['name', 'ZTEST REGLA DOS'], ['description', 'Una descripción'], ['settings', ['capacities' => [['people' => 1, 'time' => 90, 'time_unit' => 'min'], ['people' => 3, 'time' => 40, 'time_unit' => 'min']]]]] as [$field, $value]) {
            $before = $this->attributes($rule);

            $this->edit($rule, [$field => $value])->assertOk();

            $this->assertSame([$field], array_keys(array_diff_assoc($this->attributes($rule), $before)), "Regla: al enviar solo {$field}");
            $this->assertSame($relations, $this->relationsOf($rule));
        }
    }

    public function test_a_relation_key_with_null_empties_it_and_an_absent_key_is_not_touched(): void
    {
        $rule = $this->lotsRule();
        $this->actingAsUpdater('Rule');

        $this->edit($rule, ['name' => 'ZTEST REGLA DOS'])->assertOk();
        $this->assertSame(['process' => $this->lots_process->id, 'trademark' => $this->trademark->id], $this->relationsOf($rule));

        $this->edit($rule, ['relations' => ['trademark' => null]])->assertOk();
        $this->assertSame(['process' => $this->lots_process->id], $this->relationsOf($rule));
        $this->assertSame('ZTEST REGLA DOS', $rule->fresh()->name);

        $this->sync($rule, ['trademark' => $this->trademark->id]);
        $this->edit($rule, ['relations' => ['trademark' => '']])->assertOk();
        $this->assertSame(['process' => $this->lots_process->id], $this->relationsOf($rule));

        $this->sync($rule, ['trademark' => $this->trademark->id]);
        $this->edit($rule, ['relations' => ['trademark' => []]])->assertOk();
        $this->assertSame(['process' => $this->lots_process->id], $this->relationsOf($rule));
    }

    public function test_a_relation_changes_alone_and_the_process_cannot_be_emptied(): void
    {
        $rule = $this->lotsRule();
        $this->actingAsUpdater('Rule');

        $this->edit($rule, ['relations' => ['trademark' => $this->other_trademark->id]])->assertOk();
        $this->assertSame(['process' => $this->lots_process->id, 'trademark' => $this->other_trademark->id], $this->relationsOf($rule));

        $this->edit($rule, ['relations' => ['process' => null]])->assertStatus(422)->assertJsonValidationErrors(['relations.process']);
        $this->edit($rule, ['relations' => ['process' => 999999]])->assertStatus(422)->assertJsonValidationErrors(['relations.process']);
        $this->edit($rule, ['relations' => ['inventada' => 5]])->assertStatus(422)->assertJsonValidationErrors(['relations.inventada']);
        $this->edit($rule, ['relations' => ['trademark' => 999999]])->assertStatus(422)->assertJsonValidationErrors(['relations.trademark']);
        $this->assertSame(['process' => $this->lots_process->id, 'trademark' => $this->other_trademark->id], $this->relationsOf($rule));
    }

    public function test_the_hierarchy_is_checked_with_the_stored_values_and_nothing_is_emptied_in_silence(): void
    {
        $rule = $this->rule(['process' => $this->lots_process->id, 'subprocess' => $this->lots_subprocess->id, 'operation' => $this->lots_operation->id]);
        $this->actingAsUpdater('Rule');
        $single = [['people' => 1, 'time' => 60, 'time_unit' => 'min']];
        $before = $this->relationsOf($rule);

        $this->edit($rule, ['relations' => ['process' => $this->units_process->id]])->assertStatus(422)->assertJsonValidationErrors(['relations.subprocess']);
        $this->assertSame($before, $this->relationsOf($rule));

        $this->edit($rule, ['relations' => ['subprocess' => null]])->assertStatus(422)->assertJsonValidationErrors(['relations.subprocess']);

        $this->edit($rule, ['relations' => ['process' => $this->units_process->id, 'subprocess' => null, 'operation' => null], 'settings' => ['capacities' => $single]])->assertOk();
        $this->assertSame(['process' => $this->units_process->id], $this->relationsOf($rule));
    }

    public function test_the_subprocess_and_the_operation_must_belong_to_their_parents(): void
    {
        $rule = $this->rule(['process' => $this->lots_process->id]);
        $this->actingAsUpdater('Rule');

        $this->edit($rule, ['relations' => ['subprocess' => $this->units_subprocess->id]])->assertStatus(422)->assertJsonValidationErrors(['relations.subprocess']);
        $this->edit($rule, ['relations' => ['operation' => $this->lots_operation->id]])->assertStatus(422)->assertJsonValidationErrors(['relations.subprocess']);
        $this->edit($rule, ['relations' => ['subprocess' => $this->lots_subprocess->id, 'operation' => $this->lots_operation->id]])->assertOk();
        $this->assertSame($this->lots_operation->id, $this->relationsOf($rule)['operation']);
    }

    public function test_the_capacities_follow_the_measurement_of_the_scope_that_would_remain(): void
    {
        $rule = $this->lotsRule();
        $this->actingAsUpdater('Rule');

        $response = $this->edit($rule, ['relations' => ['process' => $this->units_process->id]])->assertStatus(422);
        $this->assertStringContainsString('envía también las capacidades', $response->json('errors')['settings.capacities'][0]);
        $this->assertSame($this->lots_process->id, $this->relationsOf($rule)['process']);

        $this->edit($rule, ['settings' => ['capacities' => [['people' => 1, 'time' => 60, 'time_unit' => 'min'], ['people' => 2, 'time' => 30, 'time_unit' => 'min']]]])->assertOk();
        $this->edit($rule, ['settings' => ['capacities' => [['people' => 1, 'time' => 60, 'time_unit' => 'min'], ['people' => 2, 'time' => 90, 'time_unit' => 'min']]]])
            ->assertStatus(422)->assertJsonValidationErrors(['settings.capacities.1.time']);

        $this->edit($rule, ['relations' => ['process' => $this->units_process->id], 'settings' => ['capacities' => [['people' => 1, 'time' => 60, 'time_unit' => 'min']]]])->assertOk();
        $this->edit($rule, ['settings' => ['capacities' => [['people' => 1, 'time' => 60, 'time_unit' => 'min'], ['people' => 2, 'time' => 30, 'time_unit' => 'min']]]])
            ->assertStatus(422)->assertJsonValidationErrors(['settings.capacities']);
    }

    public function test_the_capacities_cannot_be_emptied_and_an_absent_block_is_not_touched(): void
    {
        $rule = $this->lotsRule();
        $this->actingAsUpdater('Rule');
        $settings = $rule->fresh()->getRawOriginal('settings');

        $this->edit($rule, ['settings' => ['capacities' => []]])->assertStatus(422)->assertJsonValidationErrors(['settings.capacities']);
        $this->edit($rule, ['settings' => []])->assertStatus(422)->assertJsonValidationErrors(['settings']);
        $this->edit($rule, ['name' => 'ZTEST REGLA TRES'])->assertOk();

        $this->assertSame($settings, $rule->fresh()->getRawOriginal('settings'));
    }

    public function test_the_combination_of_relations_cannot_repeat_but_the_other_edits_are_not_blocked_by_it(): void
    {
        $rule = $this->lotsRule();
        $this->rule(['process' => $this->lots_process->id, 'trademark' => $this->other_trademark->id], null, 'ZTEST REGLA OTRA');
        $this->actingAsUpdater('Rule');

        $this->edit($rule, ['relations' => ['trademark' => $this->other_trademark->id]])->assertStatus(422)->assertJsonValidationErrors(['signature']);
        $this->edit($rule, ['name' => 'ZTEST REGLA CUATRO'])->assertOk();
        $this->assertSame(['process' => $this->lots_process->id, 'trademark' => $this->trademark->id], $this->relationsOf($rule));
    }

    public function test_the_description_is_validated_no_fields_and_unchanged_values_are_reported(): void
    {
        $rule = $this->lotsRule();
        $this->actingAsUpdater('Rule');

        $this->edit($rule, ['description' => str_repeat('A', 256)])->assertStatus(422)->assertJsonValidationErrors(['description']);
        $this->edit($rule, ['name' => ''])->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->edit($rule, [])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->edit($rule, ['relations' => []])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->edit($rule, [
            'name' => ' ZTEST REGLA UNO ',
            'description' => null,
            'settings' => ['capacities' => [['people' => 4, 'time' => 30, 'time_unit' => 'min'], ['people' => 2, 'time' => 60, 'time_unit' => 'min']]],
            'relations' => ['process' => $this->lots_process->id, 'trademark' => $this->trademark->id, 'subprocess' => null],
        ])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
    }

    public function test_the_full_body_the_screen_used_to_send_still_works_and_the_audit_only_shows_what_changed(): void
    {
        $rule = $this->lotsRule();
        $this->actingAsUpdater('Rule');

        $this->edit($rule, [
            'name' => 'ZTEST REGLA UNO',
            'relations' => ['process' => $this->lots_process->id, 'trademark' => $this->trademark->id],
            'settings' => ['capacities' => [['people' => 2, 'time' => 60, 'time_unit' => 'min'], ['people' => 4, 'time' => 20, 'time_unit' => 'min']]],
        ])->assertOk();

        $audit = $rule->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertSame(['settings'], array_keys($audit->new_values));
        $this->assertSame(['process' => $this->lots_process->id, 'trademark' => $this->trademark->id], $this->relationsOf($rule));
    }
}
