<?php

namespace Tests\Feature;

use App\Exports\SupplyExport;
use App\Models\Color;
use App\Models\Supply;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Excel de insumos: encabezados en español, formato, campos sin dato en blanco, relaciones cargadas de una vez y el mismo
 * archivo se puede importar de vuelta.
 */
class SupplyExportTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    public function test_the_export_has_spanish_headers_style_blank_cells_and_can_be_imported_back(): void
    {
        $colors = [
            $this->make('Color', ['name' => 'ZTEST ROJO', 'description' => 'ZTEST', 'settings' => ['code' => 'ZT1']]),
            $this->make('Color', ['name' => 'ZTEST AZUL', 'description' => 'ZTEST', 'settings' => ['code' => 'ZT2']]),
        ];
        $type = $this->make('SupplyType', ['name' => 'ZTEST TIPO EXCEL', 'description' => 'ZTEST', 'settings' => ['form' => [
            ['id' => 1, 'field' => 'width', 'label' => 'ANCHO', 'type' => 'number', 'rules' => ['nullable', 'numeric']],
            ['id' => 2, 'field' => 'color_id', 'label' => 'COLORES', 'type' => 'selectdinamic', 'path' => 'name', 'model' => Color::class, 'cardinality' => 'multiple', 'rules' => ['exists:subitems,id,item_id,App\Models\Color::ITEM_ID']],
        ]]]);

        $first = $this->make('Supply', ['name' => 'ZTEST INSUMO A', 'description' => 'ZTEST A', 'settings' => ['values' => ['width' => 12.5]]]);
        $second = $this->make('Supply', ['name' => 'ZTEST INSUMO B', 'description' => 'ZTEST B', 'settings' => ['values' => []]]);
        foreach ([$first, $second] as $supply) {
            $supply->supply_type()->sync([$type->id]);
        }
        $first->related(Color::class)->sync([$colors[0]->id, $colors[1]->id]);

        $path = tempnam(sys_get_temp_dir(), 'exp').'.xlsx';
        file_put_contents($path, Excel::raw(new SupplyExport($type->id), \Maatwebsite\Excel\Excel::XLSX));
        $book = IOFactory::load($path);

        $this->assertSame(['INSUMOS', 'COLORES'], $book->getSheetNames());

        $sheet = $book->getSheetByName('INSUMOS');
        $this->assertSame(['NOMBRE', 'DESCRIPCIÓN', 'ANCHO'], [$sheet->getCell('A1')->getValue(), $sheet->getCell('B1')->getValue(), $sheet->getCell('C1')->getValue()]);
        $this->assertSame('FF23227F', $sheet->getStyle('A1')->getFill()->getStartColor()->getARGB());
        $this->assertTrue($sheet->getStyle('A1')->getFont()->getBold());
        $this->assertSame('A2', $sheet->getFreezePane());
        $this->assertSame('A1:C1', $sheet->getAutoFilter()->getRange());
        $this->assertSame(12.5, $sheet->getCell('C2')->getValue());
        $this->assertNull($sheet->getCell('C3')->getValue());

        $relations = $book->getSheetByName('COLORES');
        $this->assertSame(['INSUMO', 'COLORES'], [$relations->getCell('A1')->getValue(), $relations->getCell('B1')->getValue()]);
        $this->assertSame(2, $relations->getHighestRow() - 1);

        $this->actingAs($this->makeUser(['supply_types.supplies.import']), 'sanctum');
        $first->related(Color::class)->sync([]);

        $this->post('/api/typification/supply_types/supplies/import/'.$type->id, [
            'file' => new UploadedFile($path, 'insumos.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ], ['Accept' => 'application/json'])->assertSuccessful();

        $this->assertEqualsCanonicalizing([$colors[0]->id, $colors[1]->id], Supply::find($first->id)->related(Color::class)->pluck('subitems.id')->all());
        $this->assertSame(12.5, (float) Supply::find($first->id)->settings->values->width);
    }
}
