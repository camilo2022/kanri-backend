<?php

namespace Tests\Support;

use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\Process;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;

/**
 * Un traslado pendiente entre dos procesos encadenados (origen y destino) con cantidades en tres tallas: 10, 20 y 5.
 */
trait MakesTransfers
{
    private Process $origin_process;

    private Process $destination_process;

    private ProductionOrderDetail $curve;

    private MovementDetail $transfer;

    /** @var array<int, \App\Models\Size> */
    private array $sizes = [];

    protected function makeTransfer(): void
    {
        $settings = ['subprocesses' => false, 'in_technical_sheet' => true, 'in_production_order' => true, 'color' => null, 'any_workstation' => false, 'reprocesses' => false, 'holding' => false];
        $this->origin_process = $this->make('Process', ['name' => 'ZTEST PROCESO ORIGEN', 'description' => 'ZTEST', 'settings' => $settings]);
        $this->destination_process = $this->make('Process', ['name' => 'ZTEST PROCESO DESTINO', 'description' => 'ZTEST', 'settings' => $settings]);
        $this->origin_process->after_processes()->sync([$this->destination_process->id]);

        foreach ([1, 2, 3] as $n) {
            $this->sizes[$n] = $this->make('Size', ['name' => 'ZTEST TALLA '.$n, 'description' => 'ZTEST', 'settings' => ['finished_product' => true]]);
        }

        $trademark = $this->make('Trademark', ['name' => 'ZTEST MARCA TRASLADO', 'description' => 'ZTEST', 'settings' => ['code' => 'ZT']]);
        $product = $this->make('Product', ['code' => 'ZTTR'.random_int(100, 999), 'trademark_id' => $trademark->id, 'subcategory_id' => $this->catalog('Subcategory', 'ZTEST SUBCATEGORIA TRASLADO')]);
        $sheet = $this->make('TechnicalSheet', [
            'product_id' => $product->id,
            'collection_id' => $this->catalog('Collection', 'ZTEST COLECCION TRASLADO'),
            'garment_type_id' => $this->catalog('GarmentType', 'ZTEST TIPO PRENDA TRASLADO'),
            'wash_tone_id' => $this->catalog('WashTone', 'ZTEST TONO TRASLADO'),
            'boot_type_id' => $this->catalog('BootType', 'ZTEST BOTA TRASLADO'),
        ]);
        $order = $this->make('ProductionOrder', [
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'technical_sheet_id' => $sheet->id,
            'consecutive' => 'ZT0000021',
            'production_place' => 'BLESS',
            'efficiency' => 85,
            'cut' => 'A',
            'width' => 1.6,
            'pocket_fabric' => false,
            'settings' => [['large' => '4.66', 'quantity' => '8']],
            'status' => ProductionOrder::APPROVED,
        ]);
        $this->curve = $this->make('ProductionOrderDetail', ['production_order_id' => $order->id, 'model_type' => Product::class, 'model_id' => $product->id, 'destination' => 'NACIONAL']);

        $origin = $this->make('Movement', ['model_type' => Process::class, 'model_id' => $this->origin_process->id, 'production_order_detail_id' => $this->curve->id]);
        $destination = $this->make('Movement', ['model_type' => Process::class, 'model_id' => $this->destination_process->id, 'production_order_detail_id' => $this->curve->id]);

        $this->transfer = $this->make('MovementDetail', ['movement_id' => $destination->id, 'model_type' => Movement::class, 'model_id' => $origin->id, 'status' => MovementDetail::PENDING]);

        foreach ([[1, 10], [2, 20], [3, 5]] as [$n, $quantity]) {
            $this->make('MovementDetailQuantity', ['movement_detail_id' => $this->transfer->id, 'size_id' => $this->sizes[$n]->id, 'quantity' => $quantity]);
        }

    }
}
