<?php

namespace Tests\Feature\PartialUpdate;

use App\Models\Collection;
use App\Models\Process;
use App\Models\Size;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Validaciones que dependen de otro campo: cuando llega uno solo se compara contra lo guardado del que no llegó.
 */
class CrossValidationTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
    }

    private function edit(string $entity, $record, array $data)
    {
        return $this->putJson($this->updateUri($entity, $record), $data);
    }

    private function collection(): Collection
    {
        return $this->make('Collection', [
            'name' => 'C12090',
            'description' => 'COLOMBIA MODA 2090',
            'settings' => ['code' => '012090', 'start_date' => '2090-01-01', 'end_date' => '2090-06-30'],
        ]);
    }

    public function test_collection_description_is_checked_against_the_stored_name(): void
    {
        $record = $this->collection();
        $this->actingAsUpdater('Collection');

        $this->edit('Collection', $record, ['description' => 'COLOMBIA MODA 2089'])->assertStatus(422)->assertJsonValidationErrors(['description']);
        $this->edit('Collection', $record, ['description' => 'OTRA DESCRIPCION 2090'])->assertSuccessful();
        $this->assertSame('OTRA DESCRIPCION 2090', $record->fresh()->description);
        $this->assertSame('C12090', $record->fresh()->name);
    }

    public function test_collection_name_change_checks_the_stored_description_and_code(): void
    {
        $record = $this->collection();
        $this->actingAsUpdater('Collection');

        $this->edit('Collection', $record, ['name' => 'C12091'])->assertStatus(422)->assertJsonValidationErrors(['description', 'settings.code']);
        $this->assertSame('C12090', $record->fresh()->name);

        $this->edit('Collection', $record, ['name' => 'C12091', 'description' => 'COLOMBIA MODA 2091', 'settings' => ['code' => '012091', 'start_date' => '2091-01-01', 'end_date' => '2091-06-30']])->assertSuccessful();
        $this->assertSame('C12091', $record->fresh()->name);
    }

    public function test_collection_number_must_follow_the_last_one_of_its_year(): void
    {
        $record = $this->collection();
        $this->make('Collection', ['name' => 'C22090', 'description' => 'OTRA 2090', 'settings' => ['code' => '022090', 'start_date' => '2090-07-01', 'end_date' => '2090-12-31']]);
        $this->actingAsUpdater('Collection');

        $this->edit('Collection', $record, ['name' => 'C42090', 'description' => 'COLOMBIA MODA 2090', 'settings' => ['code' => '042090', 'start_date' => '2089-01-01', 'end_date' => '2089-06-30']])
            ->assertStatus(422)->assertJsonValidationErrors(['name']);
    }

    public function test_collection_settings_are_replaced_as_a_block_and_checked_for_overlap(): void
    {
        $record = $this->collection();
        $this->make('Collection', ['name' => 'C22090', 'description' => 'OTRA 2090', 'settings' => ['code' => '022090', 'start_date' => '2090-07-01', 'end_date' => '2090-12-31']]);
        $this->actingAsUpdater('Collection');

        $this->edit('Collection', $record, ['settings' => ['code' => '012090', 'start_date' => '2090-01-01', 'end_date' => '2090-07-15']])->assertStatus(422)->assertJsonValidationErrors(['settings.start_date']);
        $this->edit('Collection', $record, ['settings' => ['code' => '012090', 'start_date' => '2090-01-01']])->assertStatus(422)->assertJsonValidationErrors(['settings.end_date']);
        $this->edit('Collection', $record, ['settings' => ['code' => '022090', 'start_date' => '2090-01-01', 'end_date' => '2090-06-30']])->assertStatus(422)->assertJsonValidationErrors(['settings.code']);
        $this->edit('Collection', $record, ['settings' => ['code' => '012090', 'start_date' => '2090-02-01', 'end_date' => '2090-06-30']])->assertSuccessful();
        $this->assertSame('2090-02-01', $record->fresh()->settings->start_date);
    }

    public function test_collection_name_alone_does_not_touch_its_settings(): void
    {
        $record = $this->collection();
        $before = $record->fresh()->getRawOriginal('settings');
        $this->actingAsUpdater('Collection');

        $this->edit('Collection', $record, ['description' => 'OTRA DESCRIPCION 2090'])->assertSuccessful();
        $this->assertSame($before, $record->fresh()->getRawOriginal('settings'));
    }

    private function finished_size(): Size
    {
        return $this->make('Size', ['name' => 'TM', 'description' => 'TALLA M', 'settings' => ['code' => 'M', 'finished_product' => true]]);
    }

    public function test_finished_size_description_and_name_follow_the_stored_code(): void
    {
        $record = $this->finished_size();
        $this->actingAsUpdater('Size');

        $this->edit('Size', $record, ['description' => 'TALLA L'])->assertStatus(422)->assertJsonValidationErrors(['description']);
        $this->edit('Size', $record, ['description' => 'TALLA M'])->assertStatus(422)->assertJsonValidationErrors(['fields']);
        $this->edit('Size', $record, ['name' => 'TL'])->assertStatus(422)->assertJsonValidationErrors(['name']);
    }

    public function test_changing_the_code_of_a_finished_size_checks_the_stored_name_and_description(): void
    {
        $record = $this->finished_size();
        $this->actingAsUpdater('Size');

        $this->edit('Size', $record, ['settings' => ['code' => 'L', 'finished_product' => true]])
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'description']);
        $this->assertSame('M', $record->fresh()->settings->code);

        $this->edit('Size', $record, ['name' => 'TL', 'description' => 'TALLA L', 'settings' => ['code' => 'L', 'finished_product' => true]])->assertSuccessful();
        $this->assertSame('TL', $record->fresh()->name);
    }

    public function test_a_size_that_becomes_finished_is_checked_against_its_stored_name(): void
    {
        $record = $this->make('Size', ['name' => 'ZTEST TALLA', 'description' => 'ZTEST', 'settings' => ['code' => 'XS', 'finished_product' => false]]);
        $this->actingAsUpdater('Size');

        $this->edit('Size', $record, ['settings' => ['code' => 'XS', 'finished_product' => true]])
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'description']);
        $this->edit('Size', $record, ['name' => 'TXS', 'description' => 'TALLA XS', 'settings' => ['code' => 'XS', 'finished_product' => true]])->assertSuccessful();
    }

    public static function codedEntities(): array
    {
        $entities = ['BackType', 'BootType', 'GarmentType', 'WaistbandType', 'YokeType', 'WashTone', 'Color'];

        return array_combine($entities, array_map(fn ($name) => [$name], $entities));
    }

    private function settingsFor(string $entity, string $code): array
    {
        return $entity === 'Color' ? ['code' => $code, 'finished_product' => false] : ['code' => $code];
    }

    #[DataProvider('codedEntities')]
    public function test_a_repeated_code_is_rejected_and_editing_another_field_is_not_blocked_by_it(string $entity): void
    {
        $record = $this->make($entity, ['name' => 'ZTEST UNO', 'description' => 'ZTEST UNO', 'settings' => $this->settingsFor($entity, '97531')]);
        $this->make($entity, ['name' => 'ZTEST DOS', 'description' => 'ZTEST DOS', 'settings' => $this->settingsFor($entity, '97532')]);
        $this->make($entity, ['name' => 'ZTEST SIN CODIGO', 'description' => 'ZTEST SIN CODIGO', 'settings' => ['otro' => 'dato']]);
        $this->actingAsUpdater($entity);

        $this->edit($entity, $record, ['description' => 'ZTEST CAMBIADA'])->assertSuccessful();
        $this->edit($entity, $record, ['settings' => $this->settingsFor($entity, '97532')])->assertStatus(422)->assertJsonValidationErrors(['settings.code']);
        $this->edit($entity, $record, ['settings' => $this->settingsFor($entity, '97534')])->assertSuccessful();
    }

    #[DataProvider('codedEntities')]
    public function test_settings_sent_replace_the_whole_json_and_need_all_their_keys(string $entity): void
    {
        $record = $this->make($entity, ['name' => 'ZTEST UNO', 'description' => 'ZTEST UNO', 'settings' => $this->settingsFor($entity, '97531') + ['sobrante' => 'x']]);
        $this->actingAsUpdater($entity);

        $this->edit($entity, $record, ['settings' => ['sobrante' => 'y']])->assertStatus(422)->assertJsonValidationErrors(['settings.code']);
        $this->edit($entity, $record, ['settings' => $this->settingsFor($entity, '97533')])->assertSuccessful();

        $this->assertEquals((object) $this->settingsFor($entity, '97533'), $record->fresh()->settings);
    }

    public function test_the_use_of_a_production_section_is_unique_but_only_checked_when_settings_are_sent(): void
    {
        $cases = [
            'SupplierType' => ['production', ['has_person' => false, 'has_account_bank' => false]],
            'SupplyType' => ['fabric', ['has_supplies' => false, 'in_technical_sheet' => false]],
        ];

        foreach ($cases as $entity => [$paragraph, $extra]) {
            $settings = $extra + ['in_production_order' => true, 'paragraph' => $paragraph];
            $this->make($entity, ['name' => 'ZTEST UNO', 'description' => 'ZTEST UNO', 'settings' => $settings]);
            $record = $this->make($entity, ['name' => 'ZTEST DOS', 'description' => 'ZTEST DOS', 'settings' => $extra + ['in_production_order' => false, 'paragraph' => null]]);
            $this->actingAsUpdater($entity);

            $this->edit($entity, $record, ['description' => 'ZTEST DOS CAMBIADA'])->assertSuccessful();
            $this->edit($entity, $record, ['settings' => $settings])->assertStatus(422)->assertJsonValidationErrors(['settings.paragraph']);
        }
    }

    public function test_supply_type_keeps_the_form_that_configure_wrote(): void
    {
        $settings = ['has_supplies' => false, 'in_technical_sheet' => false, 'in_production_order' => false, 'paragraph' => null, 'form' => [['field' => 'color']]];
        $record = $this->make('SupplyType', ['name' => 'ZTEST UNO', 'description' => 'ZTEST UNO', 'settings' => $settings]);
        $this->actingAsUpdater('SupplyType');

        $this->edit('SupplyType', $record, ['name' => 'ZTEST NUEVO'])->assertSuccessful();
        $this->assertSame('color', $record->fresh()->settings->form[0]->field);

        $this->edit('SupplyType', $record, ['settings' => ['has_supplies' => true, 'in_technical_sheet' => false, 'in_production_order' => false]])->assertSuccessful();
        $this->assertTrue($record->fresh()->settings->has_supplies);
        $this->assertSame('color', $record->fresh()->settings->form[0]->field);
    }

    public function test_stop_range_time_is_required_only_when_settings_are_sent_and_its_type_defines_a_range(): void
    {
        $type = $this->make('StopType', ['name' => 'ZTEST TIPO', 'description' => 'ZTEST TIPO', 'settings' => ['has_defined_time_range' => true]]);
        $record = $this->make('Stop', ['name' => 'ZTEST UNO', 'description' => 'ZTEST UNO', 'settings' => ['range_time' => 5, 'waiting_units' => true]]);
        $record->stop_type()->sync([$type->id]);
        $this->actingAsUpdater('Stop');

        $this->edit('Stop', $record, ['name' => 'ZTEST NUEVO'])->assertSuccessful();
        $this->assertSame(5, $record->fresh()->settings->range_time);

        $this->edit('Stop', $record, ['settings' => ['range_time' => null]])->assertStatus(422)->assertJsonValidationErrors(['settings.range_time']);
        $this->edit('Stop', $record, ['settings' => ['range_time' => 9]])->assertSuccessful();
        $this->assertSame(9, $record->fresh()->settings->range_time);
        $this->assertTrue($record->fresh()->settings->waiting_units);
    }

    public function test_typology_processes_are_replaced_only_when_sent(): void
    {
        $processes = Process::orderBy('id')->take(3)->pluck('id')->all();
        $record = $this->make('Typology', ['name' => 'ZTEST UNO', 'description' => 'ZTEST UNO', 'settings' => ['code' => '97531']]);
        $record->processes()->sync([$processes[0], $processes[1]]);
        $this->actingAsUpdater('Typology');

        $this->edit('Typology', $record, ['name' => 'ZTEST NUEVO'])->assertSuccessful();
        $this->assertEqualsCanonicalizing([$processes[0], $processes[1]], $record->processes()->pluck('subitems.id')->all());

        $this->edit('Typology', $record, ['processes' => [$processes[2]]])->assertSuccessful();
        $this->assertSame([$processes[2]], $record->processes()->pluck('subitems.id')->all());

        $this->edit('Typology', $record, ['processes' => [999999]])->assertStatus(422)->assertJsonValidationErrors(['processes.0']);
        $this->assertSame([$processes[2]], $record->processes()->pluck('subitems.id')->all());
    }

    public function test_position_area_is_replaced_only_when_sent(): void
    {
        $area = $this->make('Area', ['name' => 'ZTEST AREA UNO', 'description' => 'ZTEST']);
        $other = $this->make('Area', ['name' => 'ZTEST AREA DOS', 'description' => 'ZTEST']);
        $record = $this->make('Position', ['name' => 'ZTEST CARGO', 'description' => 'ZTEST']);
        $record->area()->sync([$area->id]);
        $this->actingAsUpdater('Position');

        $this->edit('Position', $record, ['name' => 'ZTEST CARGO DOS'])->assertSuccessful();
        $this->assertSame([$area->id], $record->area()->pluck('subitems.id')->all());

        $this->edit('Position', $record, ['area_id' => $other->id])->assertSuccessful();
        $this->assertSame([$other->id], $record->area()->pluck('subitems.id')->all());
    }
}
