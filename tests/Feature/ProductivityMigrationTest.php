<?php

namespace Tests\Feature;

use App\Models\MovementDetailQuantity;
use App\Models\ProductivityDetail;
use App\Models\ProductivityDetailModel;
use App\Models\Rule;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Comandos de la migración de lo producido y del estándar congelado: idempotentes, con --dry-run y con la comprobación de equivalencia.
 */
class ProductivityMigrationTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function rows(ProductivityDetail $work)
    {
        return MovementDetailQuantity::produced()
            ->whereIn('id', ProductivityDetailModel::where('productivity_detail_id', $work->id)->where('model_type', MovementDetailQuantity::class)->pluck('model_id'))
            ->get();
    }

    public function test_the_commands_refuse_to_run_without_dry_run_or_force(): void
    {
        $this->makeLot();

        $this->assertSame(1, Artisan::call('productivity:migrate-produced'));
        $this->assertSame(1, Artisan::call('productivity:migrate-standard'));
    }

    public function test_migrating_the_produced_is_idempotent_and_syncs_the_row_with_the_json(): void
    {
        $this->makeLot();
        $work = $this->makeWork(['produced' => [(string) $this->received->id => 30]]);

        Artisan::call('productivity:migrate-produced', ['--dry-run' => true]);
        $this->assertCount(0, $this->rows($work), 'El dry-run no escribe');

        Artisan::call('productivity:migrate-produced', ['--force' => true]);
        $this->assertSame(30, (int) $this->rows($work)[0]->quantity);

        Artisan::call('productivity:migrate-produced', ['--force' => true]);
        $this->assertCount(1, $this->rows($work));
        $this->assertSame(1, ProductivityDetailModel::where('productivity_detail_id', $work->id)->where('model_type', MovementDetailQuantity::class)->count());

        // Si el JSON cambió, la fila se sincroniza con él (no se salta lo existente)
        $settings = (array) $work->fresh()->settings;
        $settings['produced'] = [(string) $this->received->id => 45];
        ProductivityDetail::whereKey($work->id)->update(['settings' => json_encode($settings)]);

        Artisan::call('productivity:migrate-produced', ['--force' => true]);
        $this->assertSame(45, (int) $this->rows($work)[0]->quantity);
        $this->assertCount(1, $this->rows($work));
    }

    public function test_a_negative_or_orphan_pair_is_skipped_and_reported(): void
    {
        $this->makeLot();
        $negative = $this->makeWork(['produced' => [(string) $this->received->id => -5]]);
        $orphan = $this->makeWork(['produced' => ['999999999' => 5]]);

        Artisan::call('productivity:migrate-produced', ['--force' => true]);
        $output = Artisan::output();

        $this->assertCount(0, $this->rows($negative));
        $this->assertCount(0, $this->rows($orphan));
        $this->assertStringContainsString('unidades negativas', $output);
        $this->assertStringContainsString('el traslado recibido no existe', $output);
    }

    public function test_the_standard_is_written_once_and_marked_reconstructed_when_the_rule_has_no_audit(): void
    {
        $this->makeLot();
        $work = $this->makeWork();
        Rule::whereKey($this->rule->id)->update(['settings' => json_encode(['capacities' => [['people' => 1, 'time' => 40, 'time_unit' => 'seg']]])]);
        \OwenIt\Auditing\Models\Audit::where('auditable_type', Rule::class)->where('auditable_id', $this->rule->id)->delete();

        Artisan::call('productivity:migrate-standard', ['--dry-run' => true]);
        $this->assertFalse(isset($work->fresh()->settings->standard));

        Artisan::call('productivity:migrate-standard', ['--force' => true]);
        $standard = json_decode(json_encode($work->fresh()->settings->standard), true);

        $this->assertSame('units', $standard['measurement']);
        $this->assertEquals([['people' => 1, 'time' => 40, 'time_unit' => 'seg']], $standard['capacities']);
        $this->assertEquals(['mode' => 'none', 'value' => 1], $standard['factor']);
        $this->assertTrue($standard['reconstructed']);
        $this->assertSame('2037-06-16 08:01:00', $work->fresh()->settings->scanned_at, 'El resto de settings no se toca');

        // Repetir no la toca
        Rule::whereKey($this->rule->id)->update(['settings' => json_encode(['capacities' => [['people' => 1, 'time' => 99, 'time_unit' => 'seg']]])]);
        Artisan::call('productivity:migrate-standard', ['--force' => true]);
        $this->assertEquals(40, $work->fresh()->settings->standard->capacities[0]->time);
    }

    public function test_the_standard_uses_the_rule_values_of_the_day_of_the_work_when_its_audit_proves_them(): void
    {
        Carbon::setTestNow('2036-01-01 08:00:00');
        $this->makeLot();
        $work = $this->makeWork();

        // La regla se editó después del trabajo (2037-06-16): el estándar de ese día es el de antes de la edición
        Carbon::setTestNow('2037-08-01 08:00:00');
        $rule = Rule::find($this->rule->id);
        $rule->settings = ['capacities' => [['people' => 1, 'time' => 90, 'time_unit' => 'min']]];
        $rule->save();

        Artisan::call('productivity:migrate-standard', ['--force' => true]);
        $standard = json_decode(json_encode($work->fresh()->settings->standard), true);

        $this->assertEquals([['people' => 1, 'time' => 30, 'time_unit' => 'seg']], $standard['capacities']);
        $this->assertArrayNotHasKey('reconstructed', $standard);
    }

    public function test_a_rule_created_after_the_work_is_marked_reconstructed(): void
    {
        $this->makeLot();
        $work = $this->makeWork();
        ProductivityDetail::whereKey($work->id)->update(['start' => '2020-01-01 08:00:00']);

        Artisan::call('productivity:migrate-standard', ['--force' => true]);

        $this->assertTrue($work->fresh()->settings->standard->reconstructed);
    }

    public function test_the_copied_lot_capacity_is_kept_for_its_people(): void
    {
        $this->makeLot();
        $work = $this->makeWork(['capacity' => ['people' => 1, 'time' => 12, 'time_unit' => 'min']]);

        Artisan::call('productivity:migrate-standard', ['--force' => true]);

        $this->assertEquals(12, $work->fresh()->settings->standard->capacities[0]->time);
        $this->assertSame('min', $work->fresh()->settings->standard->capacities[0]->time_unit);
    }

    public function test_the_copied_lot_capacity_is_also_kept_for_the_people_of_today(): void
    {
        $this->makeLot();
        $work = $this->makeWork(['capacity' => ['people' => 4, 'time' => 60, 'time_unit' => 'min']]);
        $this->work_employees($work, 2);

        Artisan::call('productivity:migrate-standard', ['--force' => true]);

        $standard = json_decode(json_encode($work->fresh()->settings->standard), true);
        $service = app(\App\Services\ProductivityDetailService::class);

        $this->assertEquals(60, $service->standardMinutesFrom($standard, 4));
        $this->assertEquals(60, $service->standardMinutesFrom($standard, 2), 'Hoy se usa la copia sin mirar cuántos son');
    }

    public function test_a_rule_corrected_after_the_works_uses_the_current_values(): void
    {
        Carbon::setTestNow('2036-01-01 08:00:00');
        $this->makeLot();
        $corrected = new Rule;
        $corrected->id = 27548;
        $corrected->name = 'ZTEST REGLA CORREGIDA';
        $corrected->description = null;
        $corrected->settings = ['capacities' => [['people' => 1, 'time' => 30, 'time_unit' => 'min']]];
        $corrected->save();
        $work = $this->makeWork();
        ProductivityDetail::whereKey($work->id)->update(['rule_id' => 27548]);

        Carbon::setTestNow('2037-08-01 08:00:00');
        $corrected->settings = ['capacities' => [['people' => 1, 'time' => 30, 'time_unit' => 'seg']]];
        $corrected->save();

        Artisan::call('productivity:migrate-standard', ['--force' => true]);
        $standard = json_decode(json_encode($work->fresh()->settings->standard), true);

        $this->assertEquals([['people' => 1, 'time' => 30, 'time_unit' => 'seg']], $standard['capacities']);
        $this->assertTrue($standard['reconstructed']);
    }

    private function work_employees(ProductivityDetail $work, int $count): void
    {
        foreach (range(1, $count) as $ignored) {
            $work->models()->create(['model_type' => \App\Models\Employee::class, 'model_id' => $this->employee()->id, 'settings' => []]);
        }
    }

    public function test_the_equivalence_check_passes_after_migrating_and_fails_when_a_row_differs(): void
    {
        $this->makeLot();
        $work = $this->makeWork(['produced' => [(string) $this->received->id => 30]]);
        $work->end = '2037-06-16 09:00:00';
        $work->save();

        Artisan::call('productivity:migrate-produced', ['--force' => true]);
        Artisan::call('productivity:migrate-standard', ['--force' => true]);

        $this->assertSame(0, Artisan::call('productivity:check-equivalence'), Artisan::output());

        MovementDetailQuantity::produced()->whereKey($this->rows($work)[0]->id)->update(['quantity' => 31]);

        $this->assertSame(1, Artisan::call('productivity:check-equivalence'));
        $this->assertStringContainsString('con diferencia: 1', Artisan::output());
    }

    public function test_stripping_removes_settings_produced_only_where_the_rows_are_equal_and_touches_nothing_else(): void
    {
        $this->makeLot();
        $equal = $this->makeWork(['produced' => [(string) $this->received->id => 30], 'units_at' => ['2037-06-16 08:05:00']]);
        $differs = $this->makeWork(['produced' => [(string) $this->received->id => 50]]);
        Artisan::call('productivity:migrate-produced', ['--force' => true]);
        MovementDetailQuantity::produced()->whereKey($this->rows($differs)[0]->id)->update(['quantity' => 49]);
        $updated_at = $equal->fresh()->updated_at;

        $this->assertSame(1, Artisan::call('productivity:strip-produced'));

        Artisan::call('productivity:strip-produced', ['--dry-run' => true]);
        $this->assertObjectHasProperty('produced', $equal->fresh()->settings, 'El dry-run no escribe');
        $this->assertStringContainsString('No se tocan: el JSON y las filas difieren', Artisan::output());

        Artisan::call('productivity:strip-produced', ['--force' => true]);

        $this->assertObjectNotHasProperty('produced', $equal->fresh()->settings);
        $this->assertSame('2037-06-16 08:01:00', $equal->fresh()->settings->scanned_at);
        $this->assertSame(['2037-06-16 08:05:00'], $equal->fresh()->settings->units_at);
        $this->assertEquals($updated_at, $equal->fresh()->updated_at);
        $this->assertSame(30, (int) $this->rows($equal)[0]->quantity, 'Las filas no se tocan');
        $this->assertObjectHasProperty('produced', $differs->fresh()->settings, 'Si el JSON y las filas difieren no se quita');
    }

    public function test_after_stripping_the_equivalence_check_has_nothing_left_to_compare_in_the_json(): void
    {
        $this->makeLot();
        $work = $this->makeWork(['produced' => [(string) $this->received->id => 30], 'standard' => ['measurement' => 'units', 'capacities' => [['people' => 1, 'time' => 30, 'time_unit' => 'seg']], 'factor' => ['mode' => 'none', 'value' => 1]]]);
        $work->end = '2037-06-16 09:00:00';
        $work->save();
        Artisan::call('productivity:migrate-produced', ['--force' => true]);
        Artisan::call('productivity:strip-produced', ['--force' => true]);

        $this->assertSame(0, Artisan::call('productivity:strip-produced', ['--dry-run' => true]));
        $status = Artisan::call('productivity:check-equivalence');
        $output = Artisan::output();
        $this->assertSame(0, $status, $output);
        $this->assertStringContainsString('Trabajos con filas de producido y sin settings.produced (ya en la etapa 5): 1', $output);
    }

    public function test_migrating_the_produced_refuses_to_run_after_stage_5_unless_told_otherwise(): void
    {
        $this->makeLot();
        // Un trabajo que ya dio clics sin JSON (etapa 5) y otro que todavía tiene su JSON
        $new = $this->makeWork();
        $this->makeProduced($new, $this->received, 12);
        $old = $this->makeWork(['produced' => [(string) $this->received->id => 30]]);

        $this->assertSame(1, Artisan::call('productivity:migrate-produced', ['--force' => true]));
        $this->assertStringContainsString('la etapa 5 ya pasó', Artisan::output());
        $this->assertCount(0, $this->rows($old), 'No escribió nada');
        $this->assertSame(12, (int) $this->rows($new)[0]->quantity);

        // El dry-run solo avisa
        $this->assertSame(0, Artisan::call('productivity:migrate-produced', ['--dry-run' => true]));
        $this->assertStringContainsString('la etapa 5 ya pasó', Artisan::output());
        $this->assertCount(0, $this->rows($old));

        $this->assertSame(0, Artisan::call('productivity:migrate-produced', ['--force' => true, '--ignore-stage5-guard' => true]));
        $this->assertSame(30, (int) $this->rows($old)[0]->quantity);
        $this->assertSame(12, (int) $this->rows($new)[0]->quantity);
    }

    public function test_the_equivalence_check_lists_orphan_rows(): void
    {
        $this->makeLot();
        $work = $this->makeWork();
        $row = $this->makeProduced($work, $this->received, 5);
        ProductivityDetailModel::where('model_type', MovementDetailQuantity::class)->where('model_id', $row->id)->delete();

        $this->assertSame(1, Artisan::call('productivity:check-equivalence'));
        $this->assertStringContainsString('Filas sin vínculo (huérfanas)', Artisan::output());
    }
}
