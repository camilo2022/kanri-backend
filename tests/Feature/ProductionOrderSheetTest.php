<?php

namespace Tests\Feature;

use App\Models\ProductionOrder;
use App\Models\TechnicalSheet;
use App\Services\ProductionOrderSheetService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Solo una ficha En revisión o Aprobado admite lotes; cualquier otro estado (Pendiente, Cancelado) los rechaza.
 */
class ProductionOrderSheetTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    public function test_only_a_sheet_in_review_or_approved_admits_orders(): void
    {
        $service = app(ProductionOrderSheetService::class);
        $expected = [
            TechnicalSheet::PENDING => 'Pendiente',
            TechnicalSheet::REVIEW => null,
            TechnicalSheet::APPROVED => null,
            TechnicalSheet::CANCELLED => 'Cancelado',
        ];

        $n = 0;

        foreach ($expected as $status => $blocked) {
            Schema::disableForeignKeyConstraints();
            $sheet = new TechnicalSheet;
            $sheet->forceFill(['code' => 'ZTEST-'.random_int(1000, 9999), 'consecutive' => 900000 + $n + 1, 'date' => now()->toDateString(), 'status' => $status, 'physical_sample' => false, 'number_of_buttons' => 0, 'measure_of_waistband' => 1, 'product_id' => 900000 + ++$n]
                + array_fill_keys(['collection_id', 'garment_type_id', 'subgroup_id', 'wash_tone_id', 'color_id', 'waistband_type_id', 'boot_type_id', 'yoke_type_id', 'back_type_id', 'pattern_maker_id'], 1))->save();
            Schema::enableForeignKeyConstraints();

            $this->assertSame(
                $blocked ? "No se pueden crear órdenes de producción para una ficha técnica {$blocked}. Debe estar En revisión o Aprobado." : null,
                $service->creationError($sheet->id),
                $status
            );
            $this->assertSame(
                $blocked ? "No se puede aprobar el lote: su ficha técnica está {$blocked}. Debe estar En revisión o Aprobado." : null,
                $service->approvalError($sheet->id),
                $status
            );
        }
    }

    public function test_each_destination_takes_the_product_of_the_sheet(): void
    {
        $service = app(ProductionOrderSheetService::class);
        $trademark = $this->make('Trademark', ['name' => 'ZTEST MARCA PD', 'description' => 'ZTEST']);
        $subcategory = $this->make('Subcategory', ['name' => 'ZTEST SUBCATEGORIA PD', 'description' => 'ZTEST']);
        $product = fn (string $code) => $this->make('Product', ['code' => $code, 'trademark_id' => $trademark->id, 'subcategory_id' => $subcategory->id]);
        $own = $product('ZTPD1');
        $stara = $product('ZTPD2');
        $other = $product('ZTPD3');

        Schema::disableForeignKeyConstraints();
        $sheet = new TechnicalSheet;
        $sheet->forceFill(['code' => 'ZTEST-PD', 'consecutive' => 987656, 'date' => now()->toDateString(), 'status' => TechnicalSheet::REVIEW, 'physical_sample' => false, 'number_of_buttons' => 0, 'measure_of_waistband' => 1, 'product_id' => $own->id]
            + array_fill_keys(['collection_id', 'garment_type_id', 'subgroup_id', 'wash_tone_id', 'color_id', 'waistband_type_id', 'boot_type_id', 'yoke_type_id', 'back_type_id', 'pattern_maker_id'], 1))->save();
        Schema::enableForeignKeyConstraints();
        $sheet->products()->attach($stara->id);
        $sheet->load('products');

        $this->assertNull($service->productError($sheet, 'NACIONAL', $own->id));
        $this->assertNull($service->productError($sheet, 'MEDELLIN', $own->id));
        $this->assertNull($service->productError($sheet, 'STARA', $stara->id));
        $this->assertSame('El producto no corresponde al destino NACIONAL de la ficha técnica.', $service->productError($sheet, 'NACIONAL', $other->id));
        $this->assertNotNull($service->productError($sheet, 'MEDELLIN', $stara->id));
        $this->assertNotNull($service->productError($sheet, 'STARA', $own->id));
        $this->assertNotNull($service->productError($sheet, 'STARA', $other->id));
    }

    public function test_a_new_lot_takes_the_next_letter_and_a_piece_takes_a_positive_quantity(): void
    {
        $service = app(ProductionOrderSheetService::class);
        $sheet_id = 987658;

        $lot = function (string $cut) use ($sheet_id) {
            Schema::disableForeignKeyConstraints();
            $order = new ProductionOrder;
            $order->forceFill(['consecutive' => 'ZT'.random_int(100000, 999999), 'cut' => $cut, 'technical_sheet_id' => $sheet_id, 'uuid' => (string) Str::uuid(), 'status' => 'Pendiente'])->save();
            Schema::enableForeignKeyConstraints();

            return $order;
        };

        $this->assertNull($service->newCutError($sheet_id, 'A'));
        $this->assertSame('El primer corte de esta ficha técnica debe ser A.', $service->newCutError($sheet_id, 'Z'));

        $lot('A');
        $this->assertSame('Ya existe un lote con ese corte para esta referencia.', $service->newCutError($sheet_id, 'A'));
        $this->assertSame('No es consecutivo.', $service->newCutError($sheet_id, 'D'));
        $this->assertNull($service->newCutError($sheet_id, 'b'));

        $lot('B')->delete();
        $this->assertSame('Ya existe un lote con ese corte para esta referencia.', $service->newCutError($sheet_id, 'B'), 'el eliminado conserva su letra');
        $this->assertNull($service->newCutError($sheet_id, 'C'));
        $this->assertSame('C', $service->nextCut($sheet_id));

        // Manda la letra más alta, no el último lote creado ni los huecos: con A, B, E y después D, toca F
        $lot('E');
        $lot('D');
        $this->assertSame('F', $service->nextCut($sheet_id));
        $this->assertSame('No es consecutivo.', $service->newCutError($sheet_id, 'C'), 'el hueco no se rellena');
        $this->assertNull($service->newCutError($sheet_id, 'F'));

        $lot('Z');
        $this->assertNull($service->nextCut($sheet_id));
        $this->assertSame('No se pueden crear más lotes: esta referencia ya usó el lote Z.', $service->newCutError($sheet_id, 'G'));
        $this->assertSame('A', $service->nextCut(987659), 'una ficha sin lotes empieza en A');

        foreach ([-1, 0, 'abc', '', null] as $invalid) {
            $this->assertNotNull($service->pieceQuantityError($invalid));
        }
        $this->assertNull($service->pieceQuantityError('2.5'));
    }
}
