<?php

namespace Tests\Feature;

use App\Models\Process;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Los valores de las tablas de un proceso en la ficha se validan con las reglas de la configuración guardada en el servidor:
 * las que manda el navegador no cuentan.
 */
class TechnicalSheetDetailValuesTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private TechnicalSheet $sheet;

    private TechnicalSheetDetail $detail;

    private array $schema;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->actingAs($this->makeUser(['technical_sheets.update', 'management.collections.save']), 'sanctum');

        $this->schema = [
            'static' => ['body' => [[
                ['cell' => 'th', 'label' => 'PRESILLAS'],
                ['cell' => 'td', 'type' => 'number', 'field' => 'clip', 'rules' => ['numeric', 'required', 'min:0', 'max:100']],
                ['cell' => 'td', 'type' => 'textarea', 'field' => 'observation', 'rules' => ['string', 'nullable', 'max:255']],
            ]]],
            'dinamic' => ['body' => [
                ['id' => 1, 'type' => 'number', 'field' => 'ppp', 'label' => 'P.P.P', 'rules' => ['min:1', 'max:50', 'nullable']],
                ['id' => 2, 'type' => 'text', 'field' => 'tone', 'label' => 'TONO', 'rules' => ['max:5', 'nullable', 'unique']],
            ]],
        ];

        $process = $this->make('Process', ['name' => 'ZTEST PROCESO', 'description' => 'ZTEST', 'settings' => ['schema' => $this->schema]]);

        Schema::disableForeignKeyConstraints();
        $this->sheet = new TechnicalSheet;
        $this->sheet->forceFill(['code' => 'ZTEST-V', 'consecutive' => 987654, 'date' => now()->toDateString(), 'status' => TechnicalSheet::PENDING, 'physical_sample' => false, 'number_of_buttons' => 0, 'measure_of_waistband' => 1, 'product_id' => 987654]
            + array_fill_keys(['collection_id', 'garment_type_id', 'subgroup_id', 'wash_tone_id', 'color_id', 'waistband_type_id', 'boot_type_id', 'yoke_type_id', 'back_type_id', 'pattern_maker_id'], 1))->save();
        Schema::enableForeignKeyConstraints();

        $this->detail = $this->make('TechnicalSheetDetail', ['technical_sheet_id' => $this->sheet->id, 'model_type' => Process::class, 'model_id' => $process->id, 'status' => TechnicalSheetDetail::PENDING]);
    }

    private function settings(array $static, array $rows = [], ?array $schema = null): array
    {
        $schema ??= $this->schema;

        return [
            'static' => ($schema['static'] ?? []) + ['insert_values' => true, 'values' => $static],
            'dinamic' => ($schema['dinamic'] ?? []) + ['insert_values' => $rows !== [], 'values' => $rows],
        ];
    }

    private function update(array $settings)
    {
        return $this->putJson('/api/technical_sheets/update/'.$this->sheet->id, ['technical_sheet_details' => [[
            'model_type' => $this->detail->model_type,
            'model_id' => $this->detail->model_id,
            'status' => TechnicalSheetDetail::PENDING,
            'settings' => $settings,
        ]]]);
    }

    public function test_values_follow_the_rules_stored_in_the_server_and_not_the_ones_sent(): void
    {
        $base = 'technical_sheet_details.'.$this->detail->model_id.'.settings.';

        // El navegador manda la estructura sin reglas: mandan las del servidor
        $without_rules = $this->schema;
        $without_rules['static']['body'][0][1]['rules'] = [];
        $without_rules['static']['body'][0][2]['rules'] = [];
        $without_rules['dinamic']['body'][0]['rules'] = [];

        $this->update($this->settings(['clip' => -5, 'observation' => str_repeat('A', 400)], [['id' => 7, 'ppp' => 999, 'tone' => 'AZUL']], $without_rules))
            ->assertStatus(422)
            ->assertJsonValidationErrors([$base.'static.values.clip', $base.'static.values.observation', $base.'dinamic.values.7.ppp'])
            ->assertJsonMissingValidationErrors([$base.'dinamic.values.7.tone']);

        // Sin la estructura también
        $this->update(['static' => ['insert_values' => true, 'values' => ['clip' => 'abc']]])
            ->assertStatus(422)->assertJsonValidationErrors([$base.'static.values.clip']);
        $this->update($this->settings(['clip' => 99999999999]))
            ->assertStatus(422)->assertJsonValidationErrors([$base.'static.values.clip']);

        // Un campo único no se repite entre filas
        $this->update($this->settings(['clip' => 5], [['id' => 1, 'ppp' => 10, 'tone' => 'AZUL'], ['id' => 2, 'ppp' => 12, 'tone' => 'AZUL']]))
            ->assertStatus(422)->assertJsonValidationErrors([$base.'dinamic.values.2.tone'])->assertJsonMissingValidationErrors([$base.'dinamic.values.1.tone']);

        // Una estructura que no es la del puesto ni la guardada
        $other = $this->schema;
        $other['static']['body'][0][1]['field'] = 'ztest_otro';
        $this->update($this->settings(['ztest_otro' => -5], [], $other))
            ->assertStatus(422)->assertJsonValidationErrors([$base.'static.values']);

        $this->update($this->settings(['clip' => 5, 'observation' => 'ZTEST'], [['id' => 1, 'ppp' => 10, 'tone' => 'AZUL']]))->assertSuccessful();
        $this->assertEquals(5, $this->detail->fresh()->settings->static->values->clip);
    }

    public function test_a_sheet_with_its_old_structure_follows_the_rules_it_has_stored(): void
    {
        $base = 'technical_sheet_details.'.$this->detail->model_id.'.settings.';
        $old = ['static' => ['body' => [[['cell' => 'td', 'type' => 'number', 'field' => 'ztest_viejo', 'rules' => ['numeric', 'max:10']]]]]];

        $this->detail->settings = ['static' => $old['static'] + ['insert_values' => true, 'values' => ['ztest_viejo' => 3]]];
        $this->detail->save();

        $without_rules = $old;
        $without_rules['static']['body'][0][0]['rules'] = [];
        $sent = fn (int $value) => ['static' => $without_rules['static'] + ['insert_values' => true, 'values' => ['ztest_viejo' => $value]]];

        $this->update($sent(50))->assertStatus(422)->assertJsonValidationErrors([$base.'static.values.ztest_viejo']);
        $this->update($sent(8))->assertSuccessful();
    }

    public function test_the_structure_is_checked_without_values_and_the_server_one_is_stored(): void
    {
        $base = 'technical_sheet_details.'.$this->detail->model_id.'.settings.';

        // Paso 1 del salto: una tabla con un campo inventado y sin valores
        $invented = ['static' => ['body' => [[['cell' => 'td', 'type' => 'text', 'field' => 'ztest_inventado', 'rules' => []]]]]];
        $this->update(['static' => $invented['static'] + ['insert_values' => false]])
            ->assertStatus(422)->assertJsonValidationErrors([$base.'static.values']);
        $this->postJson('/api/management/collections/save', ['id' => $this->sheet->id, 'status' => TechnicalSheet::PENDING, 'supplies' => [], 'technical_sheet_details' => [[
            'model_type' => $this->detail->model_type, 'model_id' => $this->detail->model_id, 'status' => TechnicalSheetDetail::PENDING, 'settings' => ['static' => $invented['static'] + ['insert_values' => false]],
        ]]])->assertStatus(422)->assertJsonValidationErrors([$base.'static.values']);

        // Con los campos de la configuración pero sin reglas y con otra etiqueta, se guarda la estructura del servidor
        $altered = $this->schema;
        $altered['static']['body'][0][0]['label'] = 'ZTEST CAMBIADA';
        $altered['static']['body'][0][1]['rules'] = [];
        $altered['dinamic']['body'][0]['rules'] = [];

        $this->update($this->settings(['clip' => 5], [['id' => 1, 'ppp' => 10, 'tone' => 'AZUL']], $altered))->assertSuccessful();

        $saved = json_decode(json_encode($this->detail->fresh()->settings), true);
        $this->assertSame($this->schema['static']['body'], $saved['static']['body']);
        $this->assertSame($this->schema['dinamic']['body'], $saved['dinamic']['body']);
        $this->assertEquals(5, $saved['static']['values']['clip']);

        // Una llave de los valores que no es un campo de la tabla
        $this->update($this->settings(['clip' => 5, 'ztest_sobra' => 'X'], [['id' => 1, 'ppp' => 10, 'tone' => 'AZUL', 'ztest_sobra' => 'X']]))
            ->assertStatus(422)->assertJsonValidationErrors([$base.'static.values.ztest_sobra', $base.'dinamic.values.1.ztest_sobra'])
            ->assertJsonMissingValidationErrors([$base.'dinamic.values.1.id']);
    }

    public function test_collection_management_only_checks_the_values_that_change(): void
    {
        $key = 'technical_sheet_details.'.$this->detail->model_id.'.settings.static.values.clip';
        $stored = $this->settings(['clip' => 500]);
        $this->detail->settings = $stored;
        $this->detail->save();

        $errors = fn (array $settings) => array_keys($this->postJson('/api/management/collections/save', [
            'id' => $this->sheet->id,
            'status' => TechnicalSheet::PENDING,
            'technical_sheet_details' => [['model_type' => $this->detail->model_type, 'model_id' => $this->detail->model_id, 'status' => TechnicalSheetDetail::PENDING, 'settings' => $settings]],
            'supplies' => [],
        ])->assertStatus(422)->json('errors'));

        // El valor histórico fuera de regla que se reenvía igual no bloquea; uno nuevo sí
        $this->assertNotContains($key, $errors($stored));
        $this->assertContains($key, $errors($this->settings(['clip' => 600])));
    }
}
