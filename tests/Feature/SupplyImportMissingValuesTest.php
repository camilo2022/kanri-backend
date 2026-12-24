<?php

namespace Tests\Feature;

use App\Models\Color;
use App\Models\Size;
use App\Models\Supply;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Importar insumos: lo que el Excel escribe y no existe en su catálogo se rechaza (no se guarda vacío ni se borra lo que había),
 * el color se acepta por nombre o por código, y las hojas de listas deben traer un insumo de la hoja INSUMOS.
 */
class SupplyImportMissingValuesTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private $type;

    private array $colors = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->colors['rojo'] = $this->make('Color', ['name' => 'ZTEST ROJO', 'description' => 'ZTEST', 'settings' => ['code' => 'ZT9001']]);
        $this->colors['a1'] = $this->make('Color', ['name' => 'ZTEST REPETIDO', 'description' => 'ZTEST A', 'settings' => ['code' => 'ZT9002']]);
        $this->colors['a2'] = $this->make('Color', ['name' => 'ZTEST REPETIDO', 'description' => 'ZTEST B', 'settings' => ['code' => 'ZT9003']]);
        $this->make('Size', ['name' => 'ZTEST TALLA', 'description' => 'ZTEST', 'settings' => ['finished_product' => false]]);

        $this->type = $this->make('SupplyType', ['name' => 'ZTEST TIPO FALTANTES', 'description' => 'ZTEST', 'settings' => ['form' => [
            ['id' => 1, 'field' => 'color_id', 'label' => 'COLOR', 'type' => 'selectdinamic', 'path' => 'settings.code', 'model' => Color::class, 'cardinality' => 'single', 'rules' => ['nullable']],
            ['id' => 2, 'field' => 'size_id', 'label' => 'TALLAS', 'type' => 'selectdinamic', 'path' => 'name', 'model' => Size::class, 'cardinality' => 'multiple', 'rules' => ['nullable']],
        ]]]);

        $this->actingAs($this->makeUser(['supply_types.supplies.import']), 'sanctum');
    }

    private function import(array $supplies, array $sizes = [], array $sizes_headers = ['INSUMO', 'TALLAS'])
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('INSUMOS')->fromArray(array_merge([['NOMBRE', 'DESCRIPCIÓN', 'COLOR']], $supplies));
        $book->createSheet()->setTitle('TALLAS')->fromArray(array_merge([$sizes_headers], $sizes));
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($book))->save($path);

        return $this->post('/api/typification/supply_types/supplies/import/'.$this->type->id, [
            'file' => new UploadedFile($path, 'insumos.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ], ['Accept' => 'application/json']);
    }

    private function reportPath($response): string
    {
        return Storage::disk('public')->path($response->json('file'));
    }

    public function test_a_color_is_accepted_by_name_or_by_code_and_a_repeated_name_asks_for_the_code(): void
    {
        $this->import([['ZTEST INSUMO NOMBRE', 'ZTEST A', 'ZTEST ROJO'], ['ZTEST INSUMO CODIGO', 'ZTEST B', 'ZT9001']])->assertSuccessful();

        foreach (['ZTEST INSUMO NOMBRE', 'ZTEST INSUMO CODIGO'] as $name) {
            $this->assertSame([$this->colors['rojo']->id], Supply::firstWhere('name', $name)->related(Color::class)->pluck('subitems.id')->all());
        }

        $response = $this->import([['ZTEST INSUMO AMBIGUO', 'ZTEST C', 'ZTEST REPETIDO'], ['ZTEST INSUMO DOS', 'ZTEST D', 'ZT9003']])->assertStatus(422);
        $this->assertSame('El nombre ZTEST REPETIDO corresponde a varios colores en COLOR: escribe el código.', $response->json('errors')['supplies.0.class.color_id'][0]);
        $this->assertArrayNotHasKey('supplies.1.class.color_id', $response->json('errors'));
    }

    public function test_a_value_that_does_not_exist_rejects_the_row_and_keeps_what_the_supply_had(): void
    {
        $supply = $this->make('Supply', ['name' => 'ZTEST INSUMO TIENE', 'description' => 'ZTEST V', 'settings' => ['values' => []]]);
        $supply->supply_type()->attach($this->type->id);
        $supply->related(Color::class)->sync([$this->colors['rojo']->id]);

        $response = $this->import([['ZTEST INSUMO TIENE', 'ZTEST N', 'ZTEST NO EXISTE']], [['ZTEST INSUMO TIENE', 'ZTEST TALLA FANTASMA']])->assertStatus(422);

        $errors = $response->json('errors');
        $this->assertSame('No existe en COLOR: ZTEST NO EXISTE', $errors['supplies.0.class.color_id'][0]);
        $this->assertSame('No existe en TALLAS: ZTEST TALLA FANTASMA', $errors['supplies.0.class.size_id'][0]);
        $this->assertSame([$this->colors['rojo']->id], $supply->related(Color::class)->pluck('subitems.id')->all());
        $this->assertSame('ZTEST V', Supply::find($supply->id)->description);

        Storage::fake('public');
        $report = IOFactory::load($this->reportPath($this->import([['ZTEST INSUMO TIENE', 'ZTEST N', 'ZTEST NO EXISTE']], [['ZTEST INSUMO TIENE', 'ZTEST TALLA FANTASMA']])));
        $this->assertSame('No existe en COLOR: ZTEST NO EXISTE', $report->getSheetByName('INSUMOS')->getComment('C2')->getText()->getPlainText());
        $this->assertSame('No existe en TALLAS: ZTEST TALLA FANTASMA', $report->getSheetByName('TALLAS')->getComment('B2')->getText()->getPlainText());
    }

    public function test_a_list_row_without_supply_or_with_one_missing_from_the_supplies_sheet_is_an_error(): void
    {
        $response = $this->import([['ZTEST INSUMO HOJA', 'ZTEST E', null]], [[null, 'ZTEST TALLA'], ['ZTEST OTRO INSUMO', 'ZTEST TALLA']])->assertStatus(422);

        $this->assertEqualsCanonicalizing([
            'Hoja TALLAS, fila 2: falta el insumo.',
            'Hoja TALLAS, fila 3: el insumo ZTEST OTRO INSUMO no está en la hoja INSUMOS.',
        ], $response->json('errors')['supplies']);
    }

    public function test_the_list_value_is_read_by_its_heading_not_by_the_last_column(): void
    {
        $this->make('Size', ['name' => 'ZTEST TALLA UNO', 'description' => 'ZTEST', 'settings' => ['finished_product' => false]]);

        $this->import([['ZTEST INSUMO NOTAS', 'ZTEST F', null]], [['ZTEST INSUMO NOTAS', null, 'ZTEST TALLA UNO', 'una nota']], ['INSUMO', 'OTRA', 'TALLAS', 'NOTAS'])->assertSuccessful();

        $this->assertSame(['ZTEST TALLA UNO'], Supply::firstWhere('name', 'ZTEST INSUMO NOTAS')->related(Size::class)->pluck('subitems.name')->all());
    }

    public function test_a_list_sheet_without_its_column_or_a_row_without_value_is_an_error(): void
    {
        $response = $this->import([['ZTEST INSUMO SIN', 'ZTEST G', null]], [['ZTEST INSUMO SIN', 'ZTEST TALLA']], ['INSUMO', 'OTRA'])->assertStatus(422);
        $this->assertContains('La hoja TALLAS no tiene la columna TALLAS.', $response->json('errors')['supplies']);

        Storage::fake('public');
        $response = $this->import([['ZTEST INSUMO VACIO', 'ZTEST H', null]], [[null, 'ZTEST INSUMO VACIO', null]], ['NOTA', 'INSUMO', 'TALLAS'])->assertStatus(422);
        $this->assertContains('Hoja TALLAS, fila 2: Falta TALLAS.', $response->json('errors')['supplies']);
        $report = IOFactory::load($this->reportPath($response));
        $this->assertSame('Falta TALLAS.', $report->getSheetByName('TALLAS')->getComment('C2')->getText()->getPlainText());
    }
}
