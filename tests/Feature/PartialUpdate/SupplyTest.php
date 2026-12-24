<?php

namespace Tests\Feature\PartialUpdate;

use App\Models\Color;
use App\Models\Supply;
use App\Models\SupplyType;
use App\Models\Trademark;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Insumos: edición enviando solo lo que cambia. `values` y `class` son mapas por campo del formulario del tipo de insumo:
 * ausente = intacto, presente reemplaza, presente vacío lo vacía (el obligatorio no). Las claves heredadas de los rollos
 * migrados (roll, used, entry_date…) se conservan siempre.
 */
class SupplyTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private SupplyType $type;

    private Supply $fabric;

    private Supply $supply;

    /** @var array<int, Color> */
    private array $colors = [];

    /** @var array<int, Trademark> */
    private array $trademarks = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        foreach ([1, 2, 3, 4, 5, 6] as $n) {
            $this->colors[$n] = $this->make('Color', ['name' => 'ZTEST COLOR '.$n, 'description' => 'ZTEST', 'settings' => ['code' => 'ZT'.$n]]);
        }

        foreach ([1, 2] as $n) {
            $this->trademarks[$n] = $this->make('Trademark', ['name' => 'ZTEST MARCA '.$n, 'description' => 'ZTEST', 'settings' => ['code' => 'ZM'.$n]]);
        }

        $this->type = $this->make('SupplyType', ['name' => 'ZTEST ROLLO', 'description' => 'ZTEST', 'settings' => [
            'has_supplies' => true,
            'in_technical_sheet' => false,
            'in_production_order' => true,
            'paragraph' => 'roll',
            'form' => [
                $this->column('supply_id', 'selectdinamic', ['model' => Supply::class, 'cardinality' => 'single', 'rules' => ['exists:subitems,id,item_id,App\Models\Supply::ITEM_ID', 'required']]),
                $this->column('color_id', 'selectdinamic', ['model' => Color::class, 'cardinality' => 'multiple', 'rules' => ['nullable', 'exists:subitems,id,item_id,App\Models\Color::ITEM_ID']]),
                $this->column('trademark_id', 'selectdinamic', ['model' => Trademark::class, 'cardinality' => 'multiple', 'rules' => ['required', 'exists:subitems,id,item_id,App\Models\Trademark::ITEM_ID']]),
                $this->column('width', 'number', ['rules' => ['numeric', 'required', 'min:1']]),
                $this->column('location', 'text', ['rules' => ['nullable', 'max:100']]),
            ],
        ]]);

        $this->fabric = $this->make('Supply', ['name' => 'ZTEST TELA', 'description' => 'ZTEST', 'settings' => ['values' => []]]);
        $this->fabric->related(Color::class)->sync([$this->colors[1]->id, $this->colors[2]->id, $this->colors[3]->id, $this->colors[4]->id, $this->colors[5]->id]);

        $this->supply = $this->make('Supply', ['name' => 'ZTEST ROLLO UNO', 'description' => 'ZTEST UNO', 'settings' => ['values' => [
            'width' => 150,
            'location' => 'BODEGA 1',
            'roll' => 7,
            'used' => 3,
            'entry_date' => '2026-01-05',
            'exit_date' => '2026-02-01',
            'unit' => 'MT',
        ]]]);
        $this->supply->supply_type()->sync([$this->type->id]);
        $this->supply->related(Supply::class)->sync([$this->fabric->id]);
        $this->supply->related(Color::class)->sync([$this->colors[1]->id, $this->colors[2]->id]);
        $this->supply->related(Trademark::class)->sync([$this->trademarks[1]->id]);
    }

    private function column(string $field, string $type, array $extra): array
    {
        static $id = 0;

        return ['id' => ++$id, 'field' => $field, 'label' => strtoupper($field), 'type' => $type, 'path' => 'name'] + $extra;
    }

    private function edit(array $data)
    {
        return $this->putJson($this->updateUri('Supply', $this->supply), $data);
    }

    private function colorIds(): array
    {
        return $this->supply->related(Color::class)->pluck('subitems.id')->sort()->values()->all();
    }

    private function brandIds(): array
    {
        return $this->supply->related(Trademark::class)->pluck('subitems.id')->sort()->values()->all();
    }

    private function values(): array
    {
        return json_decode(json_encode($this->supply->fresh()->settings->values), true);
    }

    public function test_name_description_and_each_value_change_alone(): void
    {
        $this->actingAsUpdater('Supply');

        $this->edit(['name' => 'ZTEST ROLLO NUEVO'])->assertSuccessful();
        $this->assertSame('ZTEST ROLLO NUEVO', $this->supply->fresh()->name);
        $this->assertSame('ZTEST UNO', $this->supply->fresh()->description);
        $this->assertSame(150, $this->values()['width']);
        $this->assertSame([$this->colors[1]->id, $this->colors[2]->id], $this->colorIds());

        $this->edit(['description' => 'ZTEST OTRA'])->assertSuccessful();
        $this->assertSame('ZTEST OTRA', $this->supply->fresh()->description);
        $this->assertSame('ZTEST ROLLO NUEVO', $this->supply->fresh()->name);

        $this->edit(['values' => ['width' => 160]])->assertSuccessful();
        $this->assertSame(160, $this->values()['width']);
        $this->assertSame('BODEGA 1', $this->values()['location']);
        $this->assertSame([$this->trademarks[1]->id], $this->brandIds());
    }

    public function test_a_catalog_field_that_changes_is_audited_with_its_visible_name_and_the_names_of_its_records(): void
    {
        $user = $this->actingAsUpdater('Supply');
        $user->givePermissionTo('supply_types.supplies.audit');
        $audit = fn () => collect($this->getJson('/api/typification/supply_types/supplies/audit/'.$this->supply->id)->assertSuccessful()->json('data.audits'))
            ->first(fn ($item) => array_key_exists('COLOR_ID', $item['new_values']));

        $this->assertNull($audit());

        $this->edit(['class' => ['color_id' => [$this->colors[1]->id, $this->colors[3]->id]]])->assertSuccessful();

        $this->assertEqualsCanonicalizing(['ZTEST COLOR 1', 'ZTEST COLOR 2'], $audit()['old_values']['COLOR_ID']);
        $this->assertEqualsCanonicalizing(['ZTEST COLOR 1', 'ZTEST COLOR 3'], $audit()['new_values']['COLOR_ID']);
    }

    public function test_legacy_keys_of_migrated_rolls_are_always_kept(): void
    {
        $this->actingAsUpdater('Supply');

        $this->edit(['values' => ['width' => 170, 'location' => 'BODEGA 2']])->assertSuccessful();
        $this->edit(['values' => ['location' => null]])->assertSuccessful();

        $values = $this->values();

        $legacy = array_intersect_key($values, array_flip(['roll', 'used', 'entry_date', 'exit_date', 'unit']));
        ksort($legacy);
        $this->assertSame(['entry_date' => '2026-01-05', 'exit_date' => '2026-02-01', 'roll' => 7, 'unit' => 'MT', 'used' => 3], $legacy);
        $this->assertSame(170, $values['width']);
        $this->assertArrayNotHasKey('location', $values);
    }

    public function test_catalog_list_sent_empty_is_emptied_and_not_sent_is_untouched(): void
    {
        $this->actingAsUpdater('Supply');

        $this->edit(['name' => 'ZTEST ROLLO DOS'])->assertSuccessful();
        $this->assertSame([$this->colors[1]->id, $this->colors[2]->id], $this->colorIds());

        $this->edit(['class' => ['color_id' => '']])->assertSuccessful();
        $this->assertSame([], $this->colorIds());
        $this->assertSame([$this->trademarks[1]->id], $this->brandIds());

        $this->edit(['class' => ['color_id' => [$this->colors[3]->id]]])->assertSuccessful();
        $this->assertSame([$this->colors[3]->id], $this->colorIds());
    }

    public function test_required_fields_cannot_be_emptied(): void
    {
        $this->actingAsUpdater('Supply');

        $this->edit(['class' => ['trademark_id' => '']])->assertStatus(422)->assertJsonValidationErrors(['class.trademark_id']);
        $this->edit(['values' => ['width' => '']])->assertStatus(422)->assertJsonValidationErrors(['values.width']);
        $this->edit(['class' => ['supply_id' => null]])->assertStatus(422)->assertJsonValidationErrors(['class.supply_id']);

        $this->assertSame([$this->trademarks[1]->id], $this->brandIds());
        $this->assertSame(150, $this->values()['width']);
    }

    public function test_roll_colors_must_belong_to_the_fabric_and_be_at_most_four(): void
    {
        $this->actingAsUpdater('Supply');

        $this->edit(['class' => ['color_id' => [$this->colors[6]->id]]])->assertStatus(422)->assertJsonValidationErrors(['class.color_id.0']);

        $this->edit(['class' => ['color_id' => array_map(fn ($c) => $c->id, array_slice($this->colors, 0, 5))]])->assertStatus(422)->assertJsonValidationErrors(['class.color_id']);

        $this->assertSame([$this->colors[1]->id, $this->colors[2]->id], $this->colorIds());
    }

    public function test_changing_the_fabric_rechecks_the_saved_colors(): void
    {
        $other = $this->make('Supply', ['name' => 'ZTEST TELA DOS', 'description' => 'ZTEST', 'settings' => ['values' => []]]);
        $other->related(Color::class)->sync([$this->colors[6]->id]);
        $this->actingAsUpdater('Supply');

        $this->edit(['class' => ['supply_id' => $other->id]])->assertStatus(422);
        $this->assertSame([$this->fabric->id], $this->supply->related(Supply::class)->pluck('subitems.id')->all());

        $this->edit(['class' => ['supply_id' => $other->id, 'color_id' => [$this->colors[6]->id]]])->assertSuccessful();
        $this->assertSame([$other->id], $this->supply->related(Supply::class)->pluck('subitems.id')->all());
        $this->assertSame([$this->colors[6]->id], $this->colorIds());
    }

    public function test_empty_and_unchanged_bodies_are_rejected(): void
    {
        $this->actingAsUpdater('Supply');

        $this->edit([])->assertStatus(422)->assertJsonValidationErrors(['fields']);
        $this->edit(['name' => 'ZTEST ROLLO UNO'])->assertStatus(422)->assertJsonValidationErrors(['fields']);
        $this->edit(['values' => ['width' => 150], 'class' => ['color_id' => [$this->colors[2]->id, $this->colors[1]->id]]])->assertStatus(422)->assertJsonValidationErrors(['fields']);
    }

    public function test_full_body_as_the_screen_sends_it_reaches_the_same_state(): void
    {
        $this->actingAsUpdater('Supply');

        $this->edit([
            'name' => 'ZTEST ROLLO UNO',
            'description' => 'ZTEST DOS',
            'values' => ['width' => 150, 'location' => 'BODEGA 1'],
            'class' => ['supply_id' => $this->fabric->id, 'color_id' => [$this->colors[1]->id, $this->colors[2]->id], 'trademark_id' => [$this->trademarks[1]->id]],
        ])->assertSuccessful();

        $this->assertSame('ZTEST DOS', $this->supply->fresh()->description);
        $this->assertSame(7, $this->values()['roll']);
        $this->assertSame([$this->colors[1]->id, $this->colors[2]->id], $this->colorIds());
    }

    public function test_audit_records_only_what_changed(): void
    {
        $this->actingAsUpdater('Supply');

        $this->edit(['name' => 'ZTEST ROLLO AUDITADO'])->assertSuccessful();

        $audit = $this->supply->audits()->latest('id')->first();

        $this->assertSame(['name'], array_keys($audit->getModified()));
    }
}
