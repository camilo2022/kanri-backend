<?php

namespace Tests\Feature;

use App\Models\Supply;
use App\Models\SupplyType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Importar insumos: el que ya existe activo y del mismo tipo se actualiza conservando lo que el Excel no trae; el de otro
 * tipo o desactivado se rechaza; si alguna fila tiene error no se guarda ninguna.
 */
class SupplyImportExistingTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private SupplyType $type;

    private SupplyType $other_type;

    protected function setUp(): void
    {
        parent::setUp();

        $form = [['id' => 1, 'field' => 'width', 'label' => 'ANCHO', 'type' => 'number', 'path' => 'name', 'rules' => ['nullable', 'numeric']]];
        $this->type = $this->make('SupplyType', ['name' => 'ZTEST TIPO UNO', 'description' => 'ZTEST TIPO UNO', 'settings' => ['form' => $form]]);
        $this->other_type = $this->make('SupplyType', ['name' => 'ZTEST TIPO DOS', 'description' => 'ZTEST TIPO DOS', 'settings' => ['form' => $form]]);
        $this->actingAs($this->makeUser(['supply_types.supplies.import']), 'sanctum');
    }

    private function supply(string $name, SupplyType $type, array $values = []): Supply
    {
        $supply = $this->make('Supply', ['name' => $name, 'description' => 'ZTEST VIEJA', 'settings' => ['values' => $values]]);
        $supply->supply_type()->attach($type->id);

        return $supply;
    }

    private function import(array $rows)
    {
        $sheet = new Spreadsheet;
        $sheet->getActiveSheet()->setTitle('SUPPLIES');
        $sheet->getActiveSheet()->fromArray(array_merge([['name', 'description', 'width']], $rows));
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($sheet))->save($path);

        return $this->post('/api/typification/supply_types/supplies/import/'.$this->type->id, [
            'file' => new UploadedFile($path, 'insumos.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ], ['Accept' => 'application/json']);
    }

    public function test_an_active_supply_of_the_same_type_is_updated_keeping_what_the_excel_does_not_bring(): void
    {
        $supply = $this->supply('ZTEST INSUMO UNO', $this->type, ['width' => 100, 'roll' => 7, 'unit' => 'MT']);

        $this->import([['ZTEST INSUMO UNO', 'ZTEST NUEVA', 150], ['ZTEST INSUMO NUEVO', 'ZTEST CREADO', 90]])->assertSuccessful();

        $values = (array) Supply::find($supply->id)->settings->values;
        $this->assertSame(150, $values['width']);
        $this->assertSame(7, $values['roll']);
        $this->assertSame('MT', $values['unit']);
        $this->assertSame('ZTEST NUEVA', Supply::find($supply->id)->description);
        $this->assertNotNull(Supply::firstWhere('name', 'ZTEST INSUMO NUEVO'));
    }

    public function test_one_of_another_type_or_deactivated_is_rejected_and_nothing_is_saved(): void
    {
        $this->supply('ZTEST INSUMO AJENO', $this->other_type);
        $this->supply('ZTEST INSUMO APAGADO', $this->type)->delete();
        $this->supply('ZTEST INSUMO AMBOS', $this->other_type)->delete();

        $response = $this->import([
            ['ZTEST INSUMO LIBRE', 'ZTEST LIBRE', 1],
            ['ZTEST INSUMO AJENO', 'ZTEST X', 2],
            ['ZTEST INSUMO APAGADO', 'ZTEST X', 3],
            ['ZTEST INSUMO AMBOS', 'ZTEST X', 4],
        ])->assertStatus(422);

        $errors = $response->json('errors');
        $this->assertSame('Ya existe en el tipo ZTEST TIPO DOS.', $errors['supplies.1.name'][0]);
        $this->assertSame('Ya existe, pero está desactivado.', $errors['supplies.2.name'][0]);
        $this->assertSame('Ya existe en el tipo ZTEST TIPO DOS.', $errors['supplies.3.name'][0]);
        $this->assertArrayNotHasKey('supplies.0.name', $errors);
        $this->assertNull(Supply::firstWhere('name', 'ZTEST INSUMO LIBRE'));
    }

    public function test_a_dash_or_empty_cell_is_no_data_accepted_if_optional_and_rejected_if_required_and_keeps_the_saved_value(): void
    {
        $supply = $this->supply('ZTEST INSUMO GUION', $this->type, ['width' => 100]);

        $this->import([['ZTEST INSUMO GUION', 'ZTEST NUEVA', '-'], ['ZTEST INSUMO VACIO', 'ZTEST VACIA', null]])->assertSuccessful();

        $this->assertSame(100, Supply::find($supply->id)->settings->values->width);
        $this->assertNotNull(Supply::firstWhere('name', 'ZTEST INSUMO VACIO'));

        $form = [['id' => 1, 'field' => 'width', 'label' => 'ANCHO', 'type' => 'number', 'path' => 'name', 'rules' => ['required', 'numeric']]];
        $this->type->settings = ['form' => $form];
        $this->type->save();

        $response = $this->import([['ZTEST INSUMO OBLIGATORIO', 'ZTEST X', '-']])->assertStatus(422);
        $this->assertArrayHasKey('supplies.0.settings.values.width', $response->json('errors'));
    }

    public function test_the_error_report_is_the_uploaded_excel_with_red_cells_and_comments(): void
    {
        Storage::fake('public');

        $response = $this->import([
            ['ZTEST INSUMO REPETIDO', 'ZTEST A', 1],
            ['ZTEST INSUMO REPETIDO', 'ZTEST B', 2],
            ['ZTEST INSUMO MALO', 'ZTEST C', 'abc'],
        ])->assertStatus(422);

        $this->assertStringEndsWith('.xlsx', $response->json('file'));
        $sheet = IOFactory::load(Storage::disk('public')->path($response->json('file')))->getSheetByName('SUPPLIES');

        $this->assertSame('ZTEST INSUMO MALO', $sheet->getCell('A4')->getValue());
        $this->assertSame('FFFFC7CE', $sheet->getStyle('C4')->getFill()->getStartColor()->getARGB());
        $this->assertNotEmpty($sheet->getComment('C4')->getText()->getPlainText());
        $this->assertSame('FFFFC7CE', $sheet->getStyle('A3')->getFill()->getStartColor()->getARGB());
        $this->assertStringContainsString('repetido', $sheet->getComment('A3')->getText()->getPlainText());
        $this->assertNotSame('FFFFC7CE', $sheet->getStyle('C2')->getFill()->getStartColor()->getARGB());
    }
}
