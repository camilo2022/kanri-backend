<?php

namespace Tests\Feature\PartialUpdate;

use App\Models\Trademark;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

class TrademarkTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
    }

    private function trademark(string $name = 'ZTEST MARCA', string $code = 'ZT1'): Trademark
    {
        $trademark = $this->make('Trademark', [
            'name' => $name,
            'description' => 'ZTEST DESCRIPCION',
            'settings' => ['code' => $code, 'validations' => [['name' => 'Referencia', 'regex' => '/^ZT\d+$/']]],
        ]);
        $trademark->group()->sync([$this->catalog('Group', 'ZTEST GRUPO '.$name)]);

        return $trademark;
    }

    private function edit(Trademark $trademark, array $data)
    {
        return $this->putJson($this->updateUri('Trademark', $trademark), $data);
    }

    private function attributes(Trademark $trademark): array
    {
        $attributes = $trademark->fresh()->getAttributes();
        unset($attributes['updated_at']);

        return $attributes;
    }

    public function test_each_field_changes_alone_and_the_rest_stays_the_same(): void
    {
        $trademark = $this->trademark();
        $group = $trademark->group()->pluck('subitems.id')->all();
        $this->actingAsUpdater('Trademark');

        foreach (['name' => 'ZTEST MARCA DOS', 'description' => 'ZTEST OTRA DESCRIPCION'] as $field => $value) {
            $before = $this->attributes($trademark);

            $this->edit($trademark, [$field => $value])->assertOk();

            $this->assertSame([$field], array_keys(array_diff_assoc($this->attributes($trademark), $before)), "Marca: al enviar solo {$field}");
            $this->assertSame($group, $trademark->group()->pluck('subitems.id')->all());
        }

        $new_group = $this->catalog('Group', 'ZTEST GRUPO NUEVO');
        $before = $this->attributes($trademark);

        $this->edit($trademark, ['group_id' => $new_group])->assertOk();

        $this->assertSame([], array_keys(array_diff_assoc($this->attributes($trademark), $before)));
        $this->assertSame([$new_group], $trademark->group()->pluck('subitems.id')->all());
    }

    public function test_settings_replace_the_block_but_keep_the_validations_written_by_configure(): void
    {
        $trademark = $this->trademark();
        $validations = $trademark->fresh()->settings->validations;
        $this->actingAsUpdater('Trademark');

        $this->edit($trademark, ['name' => 'ZTEST MARCA DOS'])->assertOk();
        $this->assertEquals($validations, $trademark->fresh()->settings->validations);
        $this->assertSame('ZT1', $trademark->fresh()->settings->code);

        $this->edit($trademark, ['settings' => ['code' => 'ZT2']])->assertOk();
        $this->assertSame('ZT2', $trademark->fresh()->settings->code);
        $this->assertEquals($validations, $trademark->fresh()->settings->validations);

        $this->edit($trademark, ['settings' => ['otro' => 'x']])->assertStatus(422)->assertJsonValidationErrors(['settings.code']);
        $this->edit($trademark, ['settings' => []])->assertStatus(422)->assertJsonValidationErrors(['settings']);
        $this->edit($trademark, ['settings' => ['code' => 'ZT2', 'validations' => []]])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
    }

    public function test_the_code_is_unique_empty_fields_and_notices(): void
    {
        $trademark = $this->trademark();
        $this->trademark('ZTEST MARCA OTRA', 'ZT9');
        $this->actingAsUpdater('Trademark');

        $this->edit($trademark, ['settings' => ['code' => 'ZT9']])->assertStatus(422)->assertJsonValidationErrors(['settings.code']);
        $this->edit($trademark, ['name' => 'ZTEST MARCA OTRA'])->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->edit($trademark, ['name' => ''])->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->edit($trademark, ['group_id' => null])->assertStatus(422)->assertJsonValidationErrors(['group_id']);
        $this->edit($trademark, [])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->edit($trademark, ['name' => ' ZTEST MARCA '])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
        $this->edit($trademark, ['settings' => ['code' => 'ZT1'], 'name' => 'ZTEST MARCA', 'group_id' => $trademark->group()->pluck('subitems.id')->first()])
            ->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
    }

    public function test_the_audit_only_records_the_field_that_changed(): void
    {
        $trademark = $this->trademark();
        $this->actingAsUpdater('Trademark');

        $this->edit($trademark, ['description' => 'ZTEST NUEVA'])->assertOk();

        $audit = $trademark->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertSame(['description'], array_keys($audit->new_values));
    }

    public function test_a_new_logo_alone_is_processed_and_nothing_else_changes(): void
    {
        Storage::fake('public');
        $trademark = $this->trademark();
        $type = 2;
        $subtype = 11;
        $this->actingAsUpdater('Trademark');
        $before = $this->attributes($trademark);

        $response = $this->post($this->updateUri('Trademark', $trademark), [
            '_method' => 'PUT',
            'logo' => ['file' => UploadedFile::fake()->image('logo.png', 100, 100), 'photo_type_id' => $type, 'photo_subtype_id' => $subtype],
        ], ['Accept' => 'application/json']);

        $response->assertOk();
        $this->assertSame($before, $this->attributes($trademark));
        $this->assertNotNull($trademark->fresh()->logo);
    }
}
