<?php

namespace Tests\Feature\PartialUpdate;

use App\Models\Process;
use App\Models\Productivity;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Editar un turno enviando solo lo que cambia. «Ahora» es 2037-06-15 10:00.
 */
class ProductivityTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->travelTo(Carbon::parse('2037-06-15 10:00:00'));
    }

    private function actAsUpdater(): void
    {
        $this->actingAsUpdater('Productivity')->processes()->sync([Process::orderBy('id')->first()->id]);
    }

    private function shift(string $date, string $start = '08:00', string $end = '17:00', array $settings = ['goal_hour' => 300, 'break' => ['start' => '12:00', 'end' => '13:00']]): Productivity
    {
        $shift = new Productivity;
        $shift->model_type = Process::class;
        $shift->model_id = Process::orderBy('id')->first()->id;
        $shift->date = $date;
        $shift->start_time = $start;
        $shift->end_time = $end;
        $shift->settings = $settings;
        $shift->save();

        return $shift;
    }

    private function row(Productivity $shift, string $start, string $end): int
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            $id = DB::table('productivity_details')->insertGetId([
                'productivity_id' => $shift->id,
                'model_type' => Process::class,
                'model_id' => $shift->model_id,
                'production_order_id' => 999001,
                'rule_id' => 999001,
                'start' => $start,
                'end' => $end,
                'settings' => json_encode(['scheduled' => ['start' => $start, 'end' => $end]]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        return $id;
    }

    private function edit(Productivity $shift, array $data)
    {
        return $this->putJson($this->updateUri('Productivity', $shift), $data);
    }

    private function attributes(Productivity $shift): array
    {
        $attributes = $shift->fresh()->getAttributes();
        unset($attributes['updated_at']);

        return $attributes;
    }

    public function test_each_field_of_a_pending_shift_changes_alone(): void
    {
        $shift = $this->shift('2037-06-16');
        $this->actAsUpdater();

        $cases = [
            'date' => ['2037-06-17', ['date']],
            'start_time' => ['09:00', ['start_time']],
            'end_time' => ['18:00', ['end_time']],
        ];

        foreach ($cases as $field => [$value, $expected]) {
            $before = $this->attributes($shift);
            $this->edit($shift, [$field => $value])->assertOk();
            $this->assertSame($expected, array_keys(array_diff_assoc($this->attributes($shift), $before)), "Turno: al enviar solo {$field}");
        }

        $before = $this->attributes($shift);
        $this->edit($shift, ['settings' => ['goal_hour' => 450]])->assertOk();
        $this->assertSame(['settings'], array_keys(array_diff_assoc($this->attributes($shift), $before)));
        $this->assertEquals(450, $shift->fresh()->settings->goal_hour);
        $this->assertSame('12:00', $shift->fresh()->settings->break->start);
    }

    public function test_the_current_hour_and_past_dates_are_only_checked_when_those_fields_arrive(): void
    {
        $shift = $this->shift('2037-06-15', '12:00', '17:00');
        $this->actAsUpdater();

        $this->edit($shift, ['settings' => ['goal_hour' => 400]])->assertOk();
        $this->edit($shift, ['start_time' => '11:00'])->assertOk();
        $this->edit($shift, ['end_time' => '10:30'])->assertStatus(422)->assertJsonValidationErrors(['end_time']);
        $this->edit($shift, ['end_time' => '09:30'])->assertStatus(422)->assertJsonValidationErrors(['end_time']);
        $this->edit($shift, ['date' => '2037-06-14'])->assertStatus(422)->assertJsonValidationErrors(['date']);
        $this->edit($shift, ['date' => '2037-06-16'])->assertOk();
        $this->assertSame('2037-06-16', $shift->fresh()->date->format('Y-m-d'));
    }

    public function test_an_end_before_the_start_is_explained_as_an_hour_when_creating_and_editing(): void
    {
        $message = 'La hora de fin debe ser posterior a la hora de inicio.';
        $user = $this->actingAsUpdater('Productivity');
        $user->givePermissionTo('productivity.store');
        $user->processes()->sync([Process::orderBy('id')->first()->id]);

        $this->postJson('/api/productivity/store', [
            'model_type' => Process::class,
            'model_id' => Process::orderBy('id')->first()->id,
            'date' => '2037-06-16',
            'start_time' => '14:00',
            'end_time' => '08:00',
            'settings' => ['goal_hour' => 300],
        ])->assertStatus(422)->assertJsonPath('errors.end_time.0', $message);

        $shift = $this->shift('2037-06-16');
        $this->edit($shift, ['end_time' => '07:00'])->assertStatus(422)->assertJsonPath('errors.end_time.0', $message);
        $this->edit($shift, ['start_time' => '18:00', 'end_time' => '17:30'])->assertStatus(422)->assertJsonPath('errors.end_time.0', $message);
    }

    public function test_the_stored_hours_are_used_when_only_one_of_them_arrives(): void
    {
        $shift = $this->shift('2037-06-16', '08:00', '17:00');
        $this->actAsUpdater();

        $this->edit($shift, ['end_time' => '07:30'])->assertStatus(422)->assertJsonValidationErrors(['end_time']);
        $this->edit($shift, ['start_time' => '17:00'])->assertStatus(422)->assertJsonValidationErrors(['end_time']);
        $this->edit($shift, ['start_time' => '16:00'])->assertOk();
        $this->assertSame('17:00:00', $shift->fresh()->end_time);
    }

    public function test_an_in_progress_shift_only_accepts_a_later_end_time(): void
    {
        $shift = $this->shift('2037-06-15', '08:00', '17:00');
        $this->actAsUpdater();

        $this->edit($shift, ['end_time' => '09:00'])->assertStatus(422)->assertJsonValidationErrors(['end_time']);
        $this->edit($shift, ['date' => '2037-06-16', 'start_time' => '07:00', 'settings' => ['goal_hour' => 1]])
            ->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->assertSame('08:00:00', $shift->fresh()->start_time);

        $this->edit($shift, ['end_time' => '18:00', 'start_time' => '07:00', 'date' => '2037-06-20'])->assertOk();
        $this->assertSame('18:00:00', $shift->fresh()->end_time);
        $this->assertSame('08:00:00', $shift->fresh()->start_time);
        $this->assertSame('2037-06-15', $shift->fresh()->date->format('Y-m-d'));
    }

    public function test_finished_and_missing_shifts_cannot_be_edited(): void
    {
        $finished = $this->shift('2037-06-14');
        $this->actAsUpdater();

        $this->edit($finished, ['end_time' => '18:00'])->assertStatus(422)->assertJsonValidationErrors(['id']);
        $this->putJson('/api/productivity/update/99999999', ['end_time' => '18:00'])->assertStatus(422)->assertJsonValidationErrors(['id']);
    }

    public function test_empty_fields_no_fields_and_unchanged_values_are_rejected(): void
    {
        $shift = $this->shift('2037-06-16');
        $this->actAsUpdater();

        $this->edit($shift, ['end_time' => ''])->assertStatus(422)->assertJsonValidationErrors(['end_time']);
        $this->edit($shift, ['date' => ''])->assertStatus(422)->assertJsonValidationErrors(['date']);
        $this->edit($shift, [])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->edit($shift, ['date' => '2037-06-16', 'start_time' => '08:00', 'end_time' => '17:00', 'settings' => ['goal_hour' => 300]])
            ->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
    }

    public function test_the_goal_is_only_required_when_settings_arrive_and_the_process_is_measured_by_lots(): void
    {
        $process = Process::orderBy('id')->first();
        $process->settings = (object) array_merge((array) $process->settings, ['productivity_measurement' => 'lots']);
        $process->save();
        $shift = $this->shift('2037-06-16', settings: ['goal_hour' => 100, 'break' => ['start' => '12:00', 'end' => '13:00']]);
        $this->actAsUpdater();

        $this->edit($shift, ['end_time' => '18:00'])->assertOk();
        $this->edit($shift, ['settings' => ['goal_hour' => null]])->assertStatus(422)->assertJsonValidationErrors(['settings.goal_hour']);
        $this->edit($shift, ['settings' => ['goal_hour' => 250]])->assertOk();
    }

    public function test_scheduled_rows_move_only_when_the_date_or_the_start_change(): void
    {
        $shift = $this->shift('2037-06-16');
        $row = $this->row($shift, '2037-06-16 09:00:00', '2037-06-16 10:00:00');
        $this->actAsUpdater();

        $this->edit($shift, ['settings' => ['goal_hour' => 500]])->assertOk();
        $this->edit($shift, ['end_time' => '18:00'])->assertOk();
        $this->assertSame('2037-06-16 09:00:00', DB::table('productivity_details')->where('id', $row)->value('start'));

        $this->edit($shift, ['start_time' => '09:00'])->assertOk();
        $this->assertSame('2037-06-16 10:00:00', DB::table('productivity_details')->where('id', $row)->value('start'));
        $this->assertSame('2037-06-16 11:00:00', json_decode(DB::table('productivity_details')->where('id', $row)->value('settings'))->scheduled->end);

        $this->edit($shift, ['date' => '2037-06-17'])->assertOk();
        $this->assertSame('2037-06-17 10:00:00', DB::table('productivity_details')->where('id', $row)->value('start'));
    }

    public function test_rows_that_would_end_outside_the_shift_block_the_change_of_hours_but_not_other_edits(): void
    {
        $shift = $this->shift('2037-06-16');
        $this->row($shift, '2037-06-16 09:00:00', '2037-06-16 16:00:00');
        $this->actAsUpdater();

        $this->edit($shift, ['end_time' => '15:00'])->assertStatus(422)->assertJsonValidationErrors(['end_time']);
        $this->edit($shift, ['start_time' => '12:00'])->assertStatus(422)->assertJsonValidationErrors(['end_time']);
        $this->edit($shift, ['settings' => ['goal_hour' => 100]])->assertOk();
    }

    public function test_the_audit_only_records_the_field_that_changed(): void
    {
        $shift = $this->shift('2037-06-16');
        $this->actAsUpdater();

        $this->edit($shift, ['end_time' => '18:00'])->assertOk();

        $audit = $shift->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertSame(['end_time'], array_keys($audit->new_values));
    }
}
