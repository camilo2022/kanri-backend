<?php

namespace Tests\Support;

use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\MovementDetailQuantity;
use App\Models\Process;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\Productivity;
use App\Models\ProductivityDetail;
use App\Models\ProductivityDetailModel;
use App\Models\Rule;
use App\Models\Subprocess;
use App\Models\Supply;
use App\Models\TechnicalSheetDetail;
use Illuminate\Support\Str;

/**
 * Un lote con su ingreso recibido (60 + 40 unidades) en un proceso con un puesto por unidades y un trabajo iniciado en
 * ese puesto. Los datos son ZTEST, dentro de la transacción de la prueba. Se usa con MakesUsers (make) y MakesPeople (catalog).
 */
trait MakesProductionLot
{
    protected Process $process;

    protected Subprocess $station;

    protected Productivity $shift;

    protected ProductionOrder $order;

    protected Rule $rule;

    protected Movement $movement;

    protected MovementDetail $received;

    protected function makeLot(): void
    {
        $this->process = $this->make('Process', ['name' => 'ZTEST PROCESO LOTE', 'description' => 'ZTEST', 'settings' => [
            'subprocesses' => true, 'subprocess_flow' => 'sequence', 'in_technical_sheet' => true, 'in_production_order' => true, 'color' => null,
            'any_workstation' => false, 'reprocesses' => false, 'holding' => false,
        ]]);

        $this->station = $this->make('Subprocess', ['name' => 'ZTEST PUESTO LOTE', 'description' => 'ZTEST', 'settings' => [
            'operations' => false, 'in_technical_sheet' => false, 'in_production_order' => false, 'color' => null, 'productivity_measurement' => 'units', 'time_multiplier' => null,
        ]]);
        $this->station->process()->sync([$this->process->id]);

        $this->shift = new Productivity;
        $this->shift->model_type = Process::class;
        $this->shift->model_id = $this->process->id;
        $this->shift->date = '2037-06-16';
        $this->shift->start_time = '08:00';
        $this->shift->end_time = '17:00';
        $this->shift->settings = ['goal_hour' => 300, 'break' => ['start' => '12:00', 'end' => '13:00']];
        $this->shift->save();

        $sizes = [];
        foreach ([1, 2] as $n) {
            $sizes[$n] = $this->make('Size', ['name' => 'ZTEST TALLA '.$n, 'description' => 'ZTEST', 'settings' => ['finished_product' => true]]);
        }

        $trademark = $this->make('Trademark', ['name' => 'ZTEST MARCA LOTE', 'description' => 'ZTEST', 'settings' => ['code' => 'ZL']]);
        $trademark->sizes()->sync(array_map(fn ($size) => $size->id, $sizes));
        $product = $this->make('Product', ['code' => 'ZTLT'.random_int(100, 999), 'trademark_id' => $trademark->id, 'subcategory_id' => $this->catalog('Subcategory', 'ZTEST SUBCATEGORIA LOTE')]);
        $sheet = $this->make('TechnicalSheet', [
            'product_id' => $product->id,
            'collection_id' => $this->catalog('Collection', 'ZTEST COLECCION LOTE'),
            'garment_type_id' => $this->catalog('GarmentType', 'ZTEST TIPO PRENDA LOTE'),
            'wash_tone_id' => $this->catalog('WashTone', 'ZTEST TONO LOTE'),
            'boot_type_id' => $this->catalog('BootType', 'ZTEST BOTA LOTE'),
        ]);
        $this->make('TechnicalSheetDetail', ['technical_sheet_id' => $sheet->id, 'model_type' => Process::class, 'model_id' => $this->process->id, 'status' => TechnicalSheetDetail::APPROVED]);

        $this->order = $this->make('ProductionOrder', [
            'uuid' => (string) Str::uuid(),
            'technical_sheet_id' => $sheet->id,
            'consecutive' => 'ZT'.random_int(1000000, 9999999),
            'production_place' => 'BLESS',
            'efficiency' => 85,
            'cut' => 'A',
            'width' => 1.6,
            'pocket_fabric' => false,
            'observation' => 'ZTEST',
            'settings' => [['large' => '4.66', 'quantity' => '8']],
            'status' => ProductionOrder::APPROVED,
        ]);

        $curve = $this->make('ProductionOrderDetail', ['production_order_id' => $this->order->id, 'model_type' => Product::class, 'model_id' => $product->id, 'destination' => 'NACIONAL']);
        $this->make('ProductionOrderDetailQuantities', ['production_order_detail_id' => $curve->id, 'size_id' => $sizes[1]->id, 'quantity' => 60]);
        $this->make('ProductionOrderDetailQuantities', ['production_order_detail_id' => $curve->id, 'size_id' => $sizes[2]->id, 'quantity' => 40]);

        $this->movement = $this->make('Movement', ['model_type' => Process::class, 'model_id' => $this->process->id, 'production_order_detail_id' => $curve->id]);
        $this->received = $this->make('MovementDetail', ['movement_id' => $this->movement->id, 'status' => MovementDetail::APPROVED]);
        $this->make('MovementDetailQuantity', ['movement_detail_id' => $this->received->id, 'size_id' => $sizes[1]->id, 'quantity' => 60]);
        $this->make('MovementDetailQuantity', ['movement_detail_id' => $this->received->id, 'size_id' => $sizes[2]->id, 'quantity' => 40]);

        $this->rule = $this->make('Rule', ['name' => 'ZTEST REGLA LOTE', 'description' => null, 'settings' => ['capacities' => [['people' => 1, 'time' => 30, 'time_unit' => 'seg']]]]);
        $this->rule->related(Process::class)->sync([$this->process->id]);
    }

    /** Rollo de tela asignado al lote (sin él, el lote no se programa ni se inicia en el primer proceso). */
    protected function makeRoll(float $meters = 100): ProductionOrderDetail
    {
        $supply = Supply::create(['name' => 'ZTEST ROLLO '.Str::upper(Str::random(8)), 'description' => 'ZTEST ROLLO', 'settings' => ['values' => ['meters' => $meters]]]);

        return ProductionOrderDetail::create([
            'production_order_id' => $this->order->id,
            'model_type' => Supply::class,
            'model_id' => $supply->id,
            'settings' => ['quantity' => $meters],
        ]);
    }

    /** Trabajo iniciado en el puesto del lote, sin empleados ni producido. */
    protected function makeWork(array $settings = []): ProductivityDetail
    {
        return $this->make('ProductivityDetail', [
            'productivity_id' => $this->shift->id,
            'model_type' => Subprocess::class,
            'model_id' => $this->station->id,
            'production_order_id' => $this->order->id,
            'rule_id' => $this->rule->id,
            'start' => '2037-06-16 08:00:00',
            'settings' => ['scanned_at' => '2037-06-16 08:01:00'] + $settings,
        ]);
    }

    /** Fila de producido del trabajo sobre un traslado recibido (sin talla) con su vínculo. */
    protected function makeProduced(ProductivityDetail $work, MovementDetail $received, int $units): MovementDetailQuantity
    {
        $quantity = new MovementDetailQuantity;
        $quantity->movement_detail_id = $received->id;
        $quantity->size_id = null;
        $quantity->quantity = $units;
        $quantity->save();

        $link = new ProductivityDetailModel;
        $link->productivity_detail_id = $work->id;
        $link->model_type = MovementDetailQuantity::class;
        $link->model_id = $quantity->id;
        $link->settings = [];
        $link->save();

        return $quantity;
    }
}
