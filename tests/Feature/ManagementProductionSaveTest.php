<?php

namespace Tests\Feature;

use App\Models\Color;
use App\Models\Process;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\Size;
use App\Models\Supply;
use App\Models\SupplyType;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;
use App\Models\Trademark;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * POST /management/production/save: sin id crea el lote (todo obligatorio); con id edita solo lo que llega, el resto queda igual y
 * las reglas que cruzan datos usan lo que el lote tendría (lo enviado o, si no llega, lo guardado).
 */
class ManagementProductionSaveTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private const FUTURE = '2037-06-20';

    private User $user;

    private User $other_user;

    private TechnicalSheet $sheet;

    private Product $product;

    private ProductionOrder $order;

    private Supply $fabric;

    private Supply $second_fabric;

    private Process $first_process;

    private Process $second_process;

    /** @var array<int, Color> */
    private array $colors = [];

    /** @var array<int, Size> */
    private array $sizes = [];

    private ProductionOrderDetail $fabric_detail;

    private ProductionOrderDetail $curve;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        $this->user = $this->makeUser(['management.production.save']);
        $this->other_user = $this->makeUser(['management.production.save']);

        foreach ([1, 2, 3] as $n) {
            $this->colors[$n] = $this->make('Color', ['name' => 'ZTEST COLOR '.$n, 'description' => 'ZTEST', 'settings' => ['code' => 'ZT'.$n]]);
            $this->sizes[$n] = $this->make('Size', ['name' => 'ZTEST TALLA '.$n, 'description' => 'ZTEST', 'settings' => ['finished_product' => true]]);
        }

        $type = $this->make('SupplyType', ['name' => 'ZTEST TELA TIPO', 'description' => 'ZTEST', 'settings' => ['has_supplies' => true, 'in_technical_sheet' => false, 'in_production_order' => true, 'paragraph' => 'fabric', 'form' => []]]);
        $this->fabric = $this->fabric('ZTEST TELA UNO', $type, [1, 2]);
        $this->second_fabric = $this->fabric('ZTEST TELA DOS', $type, [3]);

        $this->product = $this->make('Product', [
            'code' => 'ZTMP'.random_int(100, 999),
            'trademark_id' => $this->catalog('Trademark', 'ZTEST MARCA GP'),
            'subcategory_id' => $this->catalog('Subcategory', 'ZTEST SUBCATEGORIA GP'),
        ]);
        $this->sheet = $this->sheet($this->product);

        // Las tallas 1 y 2 son de la marca; la 3 no
        Trademark::find($this->product->trademark_id)->sizes()->sync([$this->sizes[1]->id, $this->sizes[2]->id]);

        $this->first_process = $this->process('ZTEST PRIMER PROCESO');
        $this->second_process = $this->process('ZTEST SEGUNDO PROCESO');
        $this->second_process->before_processes()->sync([$this->first_process->id]);

        foreach ([$this->first_process, $this->second_process] as $process) {
            $this->make('TechnicalSheetDetail', ['technical_sheet_id' => $this->sheet->id, 'model_type' => Process::class, 'model_id' => $process->id, 'status' => TechnicalSheetDetail::APPROVED]);
        }

        $this->order = $this->order($this->sheet, 'A', ProductionOrder::APPROVED);
        $this->fabric_detail = $this->make('ProductionOrderDetail', ['production_order_id' => $this->order->id, 'model_type' => Supply::class, 'model_id' => $this->fabric->id]);
        $this->curve = $this->make('ProductionOrderDetail', ['production_order_id' => $this->order->id, 'model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'NACIONAL']);
        $this->make('ProductionOrderDetailQuantities', ['production_order_detail_id' => $this->curve->id, 'size_id' => $this->sizes[1]->id, 'quantity' => 12]);
        $this->make('ProductionOrderDetailQuantities', ['production_order_detail_id' => $this->curve->id, 'size_id' => $this->sizes[2]->id, 'quantity' => 8]);
    }

    private function fabric(string $name, SupplyType $type, array $colors): Supply
    {
        $supply = $this->make('Supply', ['name' => $name, 'description' => 'ZTEST', 'settings' => ['values' => []]]);
        $supply->supply_type()->sync([$type->id]);
        $supply->related(Color::class)->sync(array_map(fn ($n) => $this->colors[$n]->id, $colors));

        return $supply;
    }

    private function sheet(Product $product): TechnicalSheet
    {
        return $this->make('TechnicalSheet', [
            'product_id' => $product->id,
            'collection_id' => $this->catalog('Collection', 'ZTEST COLECCION GP '.Str::random(4)),
            'garment_type_id' => $this->catalog('GarmentType', 'ZTEST TIPO PRENDA GP '.Str::random(4)),
            'wash_tone_id' => $this->catalog('WashTone', 'ZTEST TONO GP '.Str::random(4)),
            'boot_type_id' => $this->catalog('BootType', 'ZTEST BOTA GP '.Str::random(4)),
            'status' => TechnicalSheet::APPROVED,
        ]);
    }

    private function process(string $name, array $settings = []): Process
    {
        return $this->make('Process', ['name' => $name, 'description' => 'ZTEST', 'settings' => $settings + [
            'subprocesses' => false, 'subprocess_flow' => 'sequence', 'in_technical_sheet' => true, 'in_production_order' => true, 'color' => null,
            'any_workstation' => false, 'reprocesses' => false, 'holding' => false,
        ]]);
    }

    /**
     * El satélite abre una rama desde el primer proceso: los lotes de satélite no pasan por el segundo y los de la empresa no pasan por el satélite.
     */
    private function satelliteBranch(): Process
    {
        $satellite = $this->process('ZTEST SATELITE GP', ['paragraph' => 'production_place']);
        $satellite->before_processes()->sync([$this->first_process->id]);
        $this->make('TechnicalSheetDetail', ['technical_sheet_id' => $this->sheet->id, 'model_type' => Process::class, 'model_id' => $satellite->id, 'status' => TechnicalSheetDetail::APPROVED]);

        return $satellite;
    }

    private function inSatellite(ProductionOrder $order): void
    {
        $supplier = $this->make('Supplier', ['name' => 'ZTEST PROVEEDOR GP', 'description' => 'ZTEST', 'settings' => ['supplier_type' => null]]);
        $order->forceFill(['production_place' => 'SATELITE', 'supplier_id' => $supplier->id])->save();
    }

    private function order(TechnicalSheet $sheet, string $cut, string $status): ProductionOrder
    {
        $order = $this->make('ProductionOrder', [
            'uuid' => (string) Str::uuid(),
            'technical_sheet_id' => $sheet->id,
            'consecutive' => 'ZT'.random_int(1000000, 9999999),
            'production_place' => 'BLESS',
            'efficiency' => 85,
            'cut' => $cut,
            'width' => 1.6,
            'pocket_fabric' => false,
            'observation' => 'ZTEST',
            'priority' => 3,
            'settings' => [],
            'status' => $status,
        ]);
        $order->color()->sync([$this->colors[1]->id]);

        return $order;
    }

    private function save(array $data, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->user, 'sanctum')->postJson('/api/management/production/save', $data);
    }

    private function errorOf($response, string $key): ?string
    {
        return ((array) $response->json('errors'))[$key][0] ?? null;
    }

    /** @return array<int, string> */
    private function errorKeys($response): array
    {
        return array_keys((array) $response->json('errors'));
    }

    private function processDetail(Process $process, string $date): array
    {
        return ['id' => null, 'model_type' => Process::class, 'model_id' => $process->id, 'destination' => null, 'settings' => ['date' => $date]];
    }

    private function storeDate(ProductionOrder $order, Process $process, string $date): ProductionOrderDetail
    {
        return $this->make('ProductionOrderDetail', ['production_order_id' => $order->id, 'model_type' => Process::class, 'model_id' => $process->id, 'destination' => null, 'settings' => ['date' => $date]]);
    }

    private function curveQuantities(): array
    {
        return $this->curve->production_order_detail_quantities()->orderBy('size_id')->pluck('quantity', 'size_id')->map(fn ($quantity) => (int) $quantity)->all();
    }

    private function started(ProductionOrder $order): void
    {
        $this->make('Movement', ['model_type' => Process::class, 'model_id' => $this->first_process->id, 'production_order_detail_id' => $this->curve->id]);
    }

    public function test_each_field_edited_alone_leaves_everything_else_as_it_was(): void
    {
        $before = ProductionOrder::find($this->order->id)->only(['technical_sheet_id', 'cut', 'status', 'production_place', 'supplier_id', 'priority']);

        $this->save(['id' => $this->order->id, 'priority' => 5])->assertStatus(200);
        $order = ProductionOrder::find($this->order->id);

        $this->assertSame(5, (int) $order->priority);
        $this->assertEquals(Arr::except($before, 'priority'), Arr::except($order->only(array_keys($before)), 'priority'));
        $this->assertSame($this->colors[1]->id, $order->color()->first()->id, 'el color no se tocó');
        $this->assertSame($this->fabric->id, (int) $order->fabric->model_id, 'la tela no se tocó');
        $this->assertSame([$this->sizes[1]->id => 12, $this->sizes[2]->id => 8], $this->curveQuantities(), 'la curva no se tocó');

        // La letra de un lote guardado no se cambia (con una Z la referencia no admitiría más lotes)
        foreach (['C', 'Z'] as $cut) {
            $this->assertSame('No se puede cambiar la letra de un lote.', $this->errorOf($this->save(['id' => $this->order->id, 'cut' => $cut]), 'cut'));
        }

        $this->save(['id' => $this->order->id, 'cut' => 'A', 'priority' => 4])->assertStatus(200);
        $this->save(['id' => $this->order->id, 'priority' => 5])->assertStatus(200);
        $this->assertSame('A', ProductionOrder::find($this->order->id)->cut);

        $this->save(['id' => $this->order->id, 'status' => ProductionOrder::PENDING])->assertStatus(200);
        $this->assertSame(ProductionOrder::PENDING, ProductionOrder::find($this->order->id)->status);
        $this->assertSame(5, (int) ProductionOrder::find($this->order->id)->priority);

        $this->save(['id' => $this->order->id, 'settings' => ['priority_checks' => ['sale' => true]]])->assertStatus(200);
        $this->assertTrue((bool) data_get(ProductionOrder::find($this->order->id)->settings, 'priority_checks.sale'));
    }

    public function test_only_one_size_changed_is_a_change_and_the_other_sizes_stay(): void
    {
        $this->save(['id' => $this->order->id, 'production_order_details' => [
            ['id' => $this->curve->id, 'model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'NACIONAL', 'sizes' => [['size_id' => $this->sizes[1]->id, 'quantity' => 15]]],
        ]])->assertStatus(200);

        $this->assertSame([$this->sizes[1]->id => 15, $this->sizes[2]->id => 8], $this->curveQuantities());
    }

    public function test_editing_the_curve_does_not_leave_the_lot_without_units(): void
    {
        $curve = fn (string $destination, ?int $id, int $first, int $second) => ['id' => $id, 'model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => $destination, 'sizes' => [
            ['size_id' => $this->sizes[1]->id, 'quantity' => $first], ['size_id' => $this->sizes[2]->id, 'quantity' => $second],
        ]];

        $response = $this->save(['id' => $this->order->id, 'production_order_details' => [$curve('NACIONAL', $this->curve->id, 0, 0)]])->assertStatus(422);
        $this->assertSame('El lote no puede quedar sin unidades: al menos un destino debe tener curva.', $this->errorOf($response, 'curve'));
        $this->assertSame([$this->sizes[1]->id => 12, $this->sizes[2]->id => 8], $this->curveQuantities());

        $this->save(['id' => $this->order->id, 'production_order_details' => [$curve('NACIONAL', $this->curve->id, 0, 0), $curve('MEDELLIN', null, 5, 0)]])->assertStatus(200);
        $this->assertSame([$this->sizes[1]->id => 0, $this->sizes[2]->id => 0], $this->curveQuantities(), 'un destino sí puede quedar en 0');
    }

    public function test_a_cancelled_lot_does_not_receive_reassigned_curve(): void
    {
        $origin = $this->order($this->sheet, 'Y', ProductionOrder::APPROVED);
        $reassignment = ['id' => $this->order->id, 'reasigned_curve' => true, 'reassigned_origins' => [[
            'production_order_id' => $origin->id, 'selected_rows' => ['NACIONAL'], 'reassigned_details' => [['location' => 'NACIONAL', 'sizes' => []]],
        ]]];

        $this->assertNotSame('No se puede reasignar curva a un lote Cancelado.', $this->errorOf($this->save($reassignment), 'reassigned_origins'));
        $this->assertSame('No se puede reasignar curva a un lote Cancelado.', $this->errorOf($this->save($reassignment + ['status' => ProductionOrder::CANCELLED])->assertStatus(422), 'reassigned_origins'));

        $this->order->status = ProductionOrder::CANCELLED;
        $this->order->save();

        $this->assertSame('No se puede reasignar curva a un lote Cancelado.', $this->errorOf($this->save($reassignment)->assertStatus(422), 'reassigned_origins'));
    }

    public function test_reassigned_quantities_are_validated_and_an_origin_without_units_is_rejected(): void
    {
        $origin = $this->order($this->sheet, 'Y', ProductionOrder::APPROVED);
        $origin_curve = $this->make('ProductionOrderDetail', ['production_order_id' => $origin->id, 'model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'NACIONAL']);
        $origin_quantity = $this->make('ProductionOrderDetailQuantities', ['production_order_detail_id' => $origin_curve->id, 'size_id' => $this->sizes[1]->id, 'quantity' => 5]);
        $reassignment = fn ($quantity) => ['id' => $this->order->id, 'reasigned_curve' => true, 'reassigned_origins' => [[
            'production_order_id' => $origin->id, 'selected_rows' => ['NACIONAL'], 'reassigned_details' => [['location' => 'NACIONAL', 'sizes' => [['size_id' => $this->sizes[1]->id, 'quantity' => $quantity]]]],
        ]]];
        $key = 'reassigned_origins.0.reassigned_details';

        foreach ([-5, 0.5, 'abc', 100001] as $quantity) {
            $this->assertSame('La cantidad debe ser un número entero de 0 a 100.000.', $this->errorOf($this->save($reassignment($quantity))->assertStatus(422), $key));
        }

        $this->assertSame('Este lote no entrega ninguna unidad: indica al menos una talla con cantidad.', $this->errorOf($this->save($reassignment(0))->assertStatus(422), $key));
        $this->assertStringContainsString('se piden 6 y hay 5', $this->errorOf($this->save($reassignment(6))->assertStatus(422), $key));

        $this->assertSame(5, (int) $origin_quantity->fresh()->quantity);
        $this->assertSame(0, ProductionOrderDetail::where('production_order_id', $this->order->id)->where('model_type', ProductionOrder::class)->count());

        // La reasignación es total: sin la curva del lote que recibe, o con una que no es exactamente lo recibido, no se
        // guarda nada (el origen no pierde unidades que nadie recibe)
        $curve = fn (array $quantities) => ['production_order_details' => [[
            'id' => $this->curve->id, 'model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'NACIONAL',
            'sizes' => collect($quantities)->map(fn ($quantity, $n) => ['size_id' => $this->sizes[$n]->id, 'quantity' => $quantity])->values()->all(),
        ]]];
        $total = 'la reasignación reemplaza toda la curva';

        $this->assertStringContainsString('queda con 12 unidades de la talla ZTEST TALLA 1 y recibe 3', $this->errorOf($this->save($reassignment(3))->assertStatus(422), 'reassigned_origins'));
        $this->assertStringContainsString($total, $this->errorOf($this->save($reassignment(3) + $curve([1 => 3]))->assertStatus(422), 'reassigned_origins'), 'la talla 2 no se recibe y quedaría con 8');
        $this->assertStringContainsString($total, $this->errorOf($this->save($reassignment(3) + $curve([1 => 5, 2 => 0]))->assertStatus(422), 'reassigned_origins'), 'quedaría con más de lo recibido');

        // Esta ruta no quita destinos: uno enviado en removed_details sigue contando con lo que tiene guardado
        $removed = ['removed_details' => [['model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'NACIONAL']]];
        $this->assertStringContainsString($total, $this->errorOf($this->save($reassignment(3) + $curve([1 => 3]) + $removed)->assertStatus(422), 'reassigned_origins'), 'la talla 2 sigue con 8');
        $this->assertSame(5, (int) $origin_quantity->fresh()->quantity);
        $this->assertSame([$this->sizes[1]->id => 12, $this->sizes[2]->id => 8], $this->curveQuantities());

        $this->save($reassignment(3) + $curve([1 => 3, 2 => 0]))->assertStatus(200);
        $this->assertSame(2, (int) $origin_quantity->fresh()->quantity);
        $this->assertSame([$this->sizes[1]->id => 3, $this->sizes[2]->id => 0], $this->curveQuantities());
        $this->assertSame(1, ProductionOrderDetail::where('production_order_id', $this->order->id)->where('model_type', ProductionOrder::class)->count());
    }

    public function test_lot_details_without_a_text_type_answer_validation_errors_when_creating_and_editing(): void
    {
        $data = ['production_order_details' => ['abc', ['destination' => 'NACIONAL'], ['model_type' => ['abc']]]];
        $keys = ['production_order_details.1.model_type', 'production_order_details.2.model_type'];

        $this->actingAs($this->makeUser(['technical_sheets.production_orders.store']), 'sanctum')
            ->postJson('/api/technical_sheets/production_orders/store', $data)->assertStatus(422)->assertJsonValidationErrors($keys);
        $this->actingAs($this->makeUser(['technical_sheets.production_orders.update']), 'sanctum')
            ->putJson('/api/technical_sheets/production_orders/update/'.$this->order->id, $data)->assertStatus(422)->assertJsonValidationErrors($keys);
        $this->actingAs($this->makeUser(['technical_sheets.production_orders.store']), 'sanctum')
            ->postJson('/api/technical_sheets/production_orders/store', ['production_order_details' => 'abc'])->assertStatus(422)->assertJsonValidationErrors(['production_order_details']);
    }

    public function test_only_one_date_changed_is_a_change(): void
    {
        $this->save(['id' => $this->order->id, 'production_order_details' => [$this->processDetail($this->first_process, self::FUTURE)]])->assertStatus(200);

        $this->assertSame(self::FUTURE, ProductionOrderDetail::where('production_order_id', $this->order->id)->where('model_type', Process::class)->first()->settings->date);
    }

    public function test_only_the_color_changed_is_a_change_and_it_is_checked_against_the_stored_fabric(): void
    {
        $this->save(['id' => $this->order->id, 'color_id' => $this->colors[3]->id])
            ->assertStatus(422);
        $this->assertSame($this->colors[1]->id, $this->order->color()->first()->id, 'el color 3 no es de la tela guardada');

        $this->save(['id' => $this->order->id, 'color_id' => $this->colors[2]->id])->assertStatus(200);
        $this->assertSame($this->colors[2]->id, $this->order->color()->first()->id);
    }

    public function test_only_the_fabric_changed_is_checked_against_the_stored_color(): void
    {
        $response = $this->save(['id' => $this->order->id, 'production_order_details' => [
            ['id' => $this->fabric_detail->id, 'model_type' => Supply::class, 'model_id' => $this->second_fabric->id],
        ]]);

        $response->assertStatus(422);
        $this->assertContains('color_id', $this->errorKeys($response), 'la tela 2 no tiene el color guardado');
        $this->assertSame($this->fabric->id, (int) $this->order->fresh()->fabric->model_id);

        $this->save(['id' => $this->order->id, 'color_id' => $this->colors[3]->id, 'production_order_details' => [
            ['id' => $this->fabric_detail->id, 'model_type' => Supply::class, 'model_id' => $this->second_fabric->id],
        ]])->assertStatus(200);
        $this->assertSame($this->second_fabric->id, (int) $this->order->fresh()->fabric->model_id);
    }

    public function test_two_editions_by_different_people_on_different_fields_keep_both(): void
    {
        $this->save(['id' => $this->order->id, 'priority' => 4], $this->user)->assertStatus(200);

        $this->save(['id' => $this->order->id, 'production_order_details' => [
            ['id' => $this->curve->id, 'model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'NACIONAL', 'sizes' => [['size_id' => $this->sizes[2]->id, 'quantity' => 30]]],
        ]], $this->other_user)->assertStatus(200);

        $this->assertSame(4, (int) ProductionOrder::find($this->order->id)->priority, 'la prioridad de la primera edición sigue');
        $this->assertSame([$this->sizes[1]->id => 12, $this->sizes[2]->id => 30], $this->curveQuantities(), 'la curva de la segunda se guardó');
    }

    public function test_a_pending_order_can_be_scheduled_without_being_approved(): void
    {
        $pending = $this->order($this->sheet, 'B', ProductionOrder::PENDING);
        $this->make('ProductionOrderDetail', ['production_order_id' => $pending->id, 'model_type' => Supply::class, 'model_id' => $this->fabric->id]);

        $this->save(['id' => $pending->id, 'production_order_details' => [$this->processDetail($this->first_process, self::FUTURE)]])->assertStatus(200);

        $this->assertSame(ProductionOrder::PENDING, $pending->fresh()->status, 'programarla no la aprueba');
    }

    public function test_the_trace_lines_are_not_edited_from_here(): void
    {
        $this->order->settings = [['large' => '4.64', 'quantity' => '8']];
        $this->order->save();

        $response = $this->save(['id' => $this->order->id, 'settings' => [['large' => '900', 'quantity' => '1'], 'priority_checks' => ['sale' => true]]])->assertStatus(422);

        $this->assertSame('Las líneas del trazo se editan desde la orden de producción.', $this->errorOf($response, 'settings'));
        $this->assertSame([['large' => '4.64', 'quantity' => '8']], ProductionOrder::find($this->order->id)->traceLines());
    }

    public function test_the_priority_and_the_trace_lines_of_a_lot_do_not_erase_each_other(): void
    {
        $this->order->settings = [['large' => '4.64', 'quantity' => '8'], ['large' => '3.47', 'quantity' => '21']];
        $this->order->save();

        $this->save(['id' => $this->order->id, 'settings' => ['priority_checks' => ['sale' => true]]])->assertStatus(200);

        $order = ProductionOrder::find($this->order->id);
        $this->assertSame([['large' => '4.64', 'quantity' => '8'], ['large' => '3.47', 'quantity' => '21']], $order->traceLines(), 'guardar la prioridad conserva los trazos');
        $this->assertTrue((bool) data_get($order->settings, 'priority_checks.sale'));

        $order->settings = $order->mergedSettings([['large' => '5', 'quantity' => '3']]);
        $order->save();

        $order = ProductionOrder::find($this->order->id);
        $this->assertSame([['large' => '5', 'quantity' => '3']], $order->traceLines(), 'los trazos nuevos reemplazan a los guardados');
        $this->assertTrue((bool) data_get($order->settings, 'priority_checks.sale'), 'guardar los trazos conserva la prioridad');

        $plain = new ProductionOrder;
        $this->assertSame([['large' => '2', 'quantity' => '1']], $plain->mergedSettings([['large' => '2', 'quantity' => '1']]), 'sin prioridad sigue siendo la lista');
    }

    public function test_a_cancelled_sheet_admits_no_new_orders_nor_approvals_but_its_orders_can_still_be_cancelled(): void
    {
        $pending = $this->order($this->sheet, 'B', ProductionOrder::PENDING);
        $this->sheet->status = TechnicalSheet::CANCELLED;
        $this->sheet->save();

        $this->assertContains('status', $this->errorKeys($this->save(['id' => $pending->id, 'status' => ProductionOrder::APPROVED])));
        $this->assertSame(
            'No se puede aprobar el lote: su ficha técnica está Cancelado. Debe estar En revisión o Aprobado.',
            $this->errorOf($this->save(['id' => $pending->id, 'status' => ProductionOrder::APPROVED]), 'status')
        );
        $this->assertContains('technical_sheet_id', $this->errorKeys($this->save(['technical_sheet_id' => $this->sheet->id, 'cut' => 'C', 'status' => ProductionOrder::PENDING])));

        $this->save(['id' => $pending->id, 'status' => ProductionOrder::CANCELLED])->assertStatus(200);
        $this->assertSame(ProductionOrder::CANCELLED, $pending->fresh()->status);
    }

    public function test_a_cancelled_order_is_not_reactivated_nor_scheduled_and_priority_still_edits(): void
    {
        $cancelled = $this->order($this->sheet, 'B', ProductionOrder::CANCELLED);

        $this->assertContains('status', $this->errorKeys($this->save(['id' => $cancelled->id, 'status' => ProductionOrder::APPROVED])));
        $this->assertContains('production_order_details.'.$this->first_process->id.'.settings.date', $this->errorKeys($this->save(['id' => $cancelled->id, 'production_order_details' => [$this->processDetail($this->first_process, self::FUTURE)]])));

        $this->save(['id' => $cancelled->id, 'priority' => 1])->assertStatus(200);
    }

    public function test_an_id_sent_as_a_list_is_rejected_and_nothing_is_written(): void
    {
        $cancelled = $this->order($this->sheet, 'B', ProductionOrder::CANCELLED);

        // La lista pasaba `exists`, se revisaba contra el lote 1 y se escribía en este
        $response = $this->save(['id' => [$cancelled->id], 'status' => ProductionOrder::APPROVED]);
        $response->assertStatus(422);
        $this->assertSame(['id'], $this->errorKeys($response));
        $this->assertSame(ProductionOrder::CANCELLED, $cancelled->fresh()->status);

        foreach (['technical_sheet_id' => [$this->sheet->id], 'color_id' => [$this->colors[2]->id], 'supplier_id' => [$this->make('Supplier', ['name' => 'ZTEST PROVEEDOR LISTA', 'description' => 'ZTEST', 'settings' => ['supplier_type' => null]])->id]] as $field => $value) {
            $response = $this->save(['id' => $this->order->id, $field => $value]);
            $response->assertStatus(422);
            $this->assertSame([$field], $this->errorKeys($response), "{$field} como lista");
        }

        $this->assertSame([$this->colors[1]->id], $this->order->color()->pluck('subitems.id')->all());
        $this->assertNull($this->order->fresh()->supplier_id);
    }

    public function test_changing_to_satellite_without_a_supplier_is_rejected(): void
    {
        $response = $this->save(['id' => $this->order->id, 'production_place' => 'SATELITE']);

        $response->assertStatus(422);
        $this->assertSame('Debes elegir el satélite.', $this->errorOf($response, 'supplier_id'));
        $this->assertSame('BLESS', $this->order->fresh()->production_place);
        $this->assertSame('Debes elegir el satélite.', $this->errorOf($this->save(['production_place' => 'SATELITE'])->assertStatus(422), 'supplier_id'));
    }

    public function test_the_supplier_is_kept_for_satellite_and_cleared_when_going_back_to_bless(): void
    {
        $supplier = $this->make('Supplier', ['name' => 'ZTEST PROVEEDOR', 'description' => 'ZTEST', 'settings' => ['supplier_type' => null]]);
        $this->save(['id' => $this->order->id, 'production_place' => 'SATELITE', 'supplier_id' => $supplier->id])->assertStatus(200);
        $this->assertSame($supplier->id, (int) $this->order->fresh()->supplier_id);

        $this->save(['id' => $this->order->id, 'priority' => 1])->assertStatus(200);
        $this->assertSame($supplier->id, (int) $this->order->fresh()->supplier_id, 'editar otro campo no borra el proveedor');

        $this->save(['id' => $this->order->id, 'production_place' => 'BLESS'])->assertStatus(200);
        $this->assertNull($this->order->fresh()->supplier_id);
    }

    public function test_a_date_sent_alone_is_checked_against_the_stored_dates_of_the_neighbour_processes(): void
    {
        $this->storeDate($this->order, $this->first_process, self::FUTURE);

        $before = $this->save(['id' => $this->order->id, 'production_order_details' => [$this->processDetail($this->second_process, '2037-06-19')]]);
        $before->assertStatus(422);
        $this->assertContains('production_order_details.'.$this->second_process->id.'.settings.date', $this->errorKeys($before), 'el segundo no puede ir antes del primero guardado');

        $this->save(['id' => $this->order->id, 'production_order_details' => [$this->processDetail($this->second_process, '2037-06-21')]])->assertStatus(200);

        $after = $this->save(['id' => $this->order->id, 'production_order_details' => [$this->processDetail($this->first_process, '2037-06-22')]]);
        $after->assertStatus(422);
        $this->assertContains('production_order_details.'.$this->first_process->id.'.settings.date', $this->errorKeys($after), 'el primero no puede ir después del segundo guardado, y el error va a la celda de ese proceso');
    }

    public function test_a_product_without_id_for_an_existing_destination_is_rejected(): void
    {
        $response = $this->save(['id' => $this->order->id, 'production_order_details' => [
            ['id' => null, 'model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'NACIONAL', 'sizes' => [['size_id' => $this->sizes[1]->id, 'quantity' => 5]]],
        ]]);

        $response->assertStatus(422);
        $this->assertContains('curve.NACIONAL', $this->errorKeys($response));
        $this->assertSame(1, ProductionOrderDetail::where('production_order_id', $this->order->id)->where('model_type', Product::class)->count());

        $fabric = $this->save(['id' => $this->order->id, 'production_order_details' => [
            ['id' => null, 'model_type' => Supply::class, 'model_id' => $this->second_fabric->id],
        ]]);
        $this->assertContains('fabric_id', $this->errorKeys($fabric));
    }

    public function test_a_satellite_lot_cannot_get_a_date_in_a_process_it_does_not_go_through(): void
    {
        $satellite = $this->satelliteBranch();
        $this->inSatellite($this->order);

        $response = $this->save(['id' => $this->order->id, 'production_order_details' => [$this->processDetail($this->second_process, self::FUTURE)]]);

        $response->assertStatus(422);
        $this->assertContains('production_order_details.'.$this->second_process->id.'.settings.date', $this->errorKeys($response));
        $this->assertStringContainsString('se produce en satélite: no pasa por '.$this->second_process->name, $this->errorOf($response, 'production_order_details.'.$this->second_process->id.'.settings.date'));
        $this->assertNull(ProductionOrderDetail::where('production_order_id', $this->order->id)->where('model_type', Process::class)->where('model_id', $this->second_process->id)->first());

        $this->save(['id' => $this->order->id, 'production_order_details' => [$this->processDetail($this->first_process, self::FUTURE)]])->assertStatus(200);
        $this->save(['id' => $this->order->id, 'production_order_details' => [$this->processDetail($satellite, '2037-06-21')]])->assertStatus(200);
    }

    public function test_a_company_lot_cannot_get_a_date_in_the_satellite_process(): void
    {
        $satellite = $this->satelliteBranch();

        $response = $this->save(['id' => $this->order->id, 'production_order_details' => [$this->processDetail($satellite, self::FUTURE)]]);

        $response->assertStatus(422);
        $this->assertStringContainsString('se produce en la empresa: no pasa por '.$satellite->name, $this->errorOf($response, 'production_order_details.'.$satellite->id.'.settings.date'));
    }

    public function test_a_date_already_saved_is_not_rejected_by_the_place_rule(): void
    {
        $this->satelliteBranch();
        $this->storeDate($this->order, $this->second_process, self::FUTURE);
        $this->inSatellite($this->order);

        $this->save(['id' => $this->order->id, 'priority' => 5])->assertStatus(200);
        $this->save(['id' => $this->order->id, 'priority' => 4, 'production_order_details' => [$this->processDetail($this->second_process, self::FUTURE)]])->assertStatus(200);
        $this->assertSame(self::FUTURE, ProductionOrderDetail::where('production_order_id', $this->order->id)->where('model_id', $this->second_process->id)->first()->settings->date, 'la fecha guardada sigue');

        $changed = $this->save(['id' => $this->order->id, 'production_order_details' => [$this->processDetail($this->second_process, '2037-06-25')]]);
        $changed->assertStatus(422);
        $this->assertStringContainsString('se produce en satélite', $this->errorOf($changed, 'production_order_details.'.$this->second_process->id.'.settings.date'));
    }

    public function test_a_lot_cannot_be_approved_while_its_technical_sheet_is_pending(): void
    {
        $this->sheet->forceFill(['status' => TechnicalSheet::PENDING])->save();
        $this->order->forceFill(['status' => ProductionOrder::PENDING])->save();

        $response = $this->save(['id' => $this->order->id, 'status' => ProductionOrder::APPROVED]);

        $response->assertStatus(422);
        $this->assertSame('No se puede aprobar el lote: su ficha técnica está Pendiente. Debe estar En revisión o Aprobado.', $this->errorOf($response, 'status'));
        $this->assertSame(ProductionOrder::PENDING, $this->order->fresh()->status);

        $this->sheet->forceFill(['status' => TechnicalSheet::APPROVED])->save();
        $this->save(['id' => $this->order->id, 'status' => ProductionOrder::APPROVED])->assertStatus(200);
        $this->assertSame(ProductionOrder::APPROVED, $this->order->fresh()->status);
    }

    public function test_a_lot_already_approved_is_not_rejected_by_the_pending_sheet_rule(): void
    {
        $this->sheet->forceFill(['status' => TechnicalSheet::PENDING])->save();

        $this->save(['id' => $this->order->id, 'status' => ProductionOrder::APPROVED, 'priority' => 5])->assertStatus(200);
        $this->save(['id' => $this->order->id, 'priority' => 4])->assertStatus(200);
    }

    public function test_a_lot_cannot_change_its_technical_sheet(): void
    {
        $other_product = $this->make('Product', ['code' => 'ZTMQ'.random_int(100, 999), 'trademark_id' => $this->product->trademark_id, 'subcategory_id' => $this->product->subcategory_id]);
        $other_sheet = $this->sheet($other_product);

        $response = $this->save(['id' => $this->order->id, 'technical_sheet_id' => $other_sheet->id]);

        $response->assertStatus(422);
        $this->assertSame('No se puede cambiar la ficha de un lote.', $response->json('errors.technical_sheet_id.0'));
        $this->assertSame($this->sheet->id, (int) $this->order->fresh()->technical_sheet_id);
    }

    public function test_sending_nothing_or_the_same_values_is_not_a_change(): void
    {
        $this->assertSame('No enviaste ningún campo para actualizar.', $this->save(['id' => $this->order->id])->assertStatus(422)->json('errors.fields.0'));

        $same = $this->save(['id' => $this->order->id, 'priority' => 3, 'status' => ProductionOrder::APPROVED, 'color_id' => $this->colors[1]->id, 'production_order_details' => [
            ['id' => $this->curve->id, 'model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'NACIONAL', 'sizes' => [['size_id' => $this->sizes[1]->id, 'quantity' => 12], ['size_id' => $this->sizes[2]->id, 'quantity' => 8]]],
        ]]);

        $this->assertSame('No hiciste ningún cambio para actualizar.', $same->assertStatus(422)->json('errors.fields.0'));
    }

    public function test_a_started_lot_still_blocks_status_and_curve_but_accepts_the_rest(): void
    {
        $this->started($this->order);

        $this->assertContains('status', $this->errorKeys($this->save(['id' => $this->order->id, 'status' => ProductionOrder::PENDING])));
        $this->assertContains('cut', $this->errorKeys($this->save(['id' => $this->order->id, 'cut' => 'D'])));

        $curve = $this->save(['id' => $this->order->id, 'production_order_details' => [
            ['id' => $this->curve->id, 'model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'NACIONAL', 'sizes' => [['size_id' => $this->sizes[1]->id, 'quantity' => 99]]],
        ]]);
        $this->assertContains('curve.NACIONAL', $this->errorKeys($curve));
        $this->assertSame([$this->sizes[1]->id => 12, $this->sizes[2]->id => 8], $this->curveQuantities());

        $this->save(['id' => $this->order->id, 'priority' => 1])->assertStatus(200);
        $this->save(['id' => $this->order->id, 'production_order_details' => [$this->processDetail($this->first_process, self::FUTURE)]])->assertStatus(200);
    }

    public function test_nothing_is_repeated_inside_the_same_request(): void
    {
        $curve = fn (string $destination, int $quantity) => ['id' => null, 'model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => $destination, 'sizes' => [['size_id' => $this->sizes[1]->id, 'quantity' => $quantity]]];
        $details = fn () => ProductionOrderDetail::where('production_order_id', $this->order->id)->count();
        $before = $details();

        // Dos curvas del mismo destino
        $response = $this->save(['id' => $this->order->id, 'production_order_details' => [$curve('MEDELLIN', 5), $curve('MEDELLIN', 8)]]);
        $response->assertStatus(422);
        $this->assertContains('curve.MEDELLIN', $this->errorKeys($response));
        $this->assertSame($before, $details(), 'no se guarda la primera');

        // La misma tela o dos telas
        $fabric = fn (Supply $supply) => ['id' => $this->fabric_detail->id, 'model_type' => Supply::class, 'model_id' => $supply->id];
        $response = $this->save(['id' => $this->order->id, 'color_id' => $this->colors[3]->id, 'production_order_details' => [$fabric($this->second_fabric), ['id' => null] + $fabric($this->second_fabric)]]);
        $response->assertStatus(422);
        $this->assertContains('fabric_id', $this->errorKeys($response));
        $this->assertSame($this->fabric->id, (int) $this->order->fresh()->fabric->model_id);

        $response = $this->save(['id' => $this->order->id, 'color_id' => $this->colors[3]->id, 'production_order_details' => [$fabric($this->second_fabric), ['id' => null] + $fabric($this->fabric)]]);
        $response->assertStatus(422);
        $this->assertContains('fabric_id', $this->errorKeys($response), 'dos telas distintas');
        $this->assertSame($this->fabric->id, (int) $this->order->fresh()->fabric->model_id);

        // El mismo proceso dos veces
        $response = $this->save(['id' => $this->order->id, 'production_order_details' => [$this->processDetail($this->first_process, self::FUTURE), $this->processDetail($this->first_process, self::FUTURE)]]);
        $response->assertStatus(422);
        $this->assertContains('production_order_details.'.$this->first_process->id.'.settings.date', $this->errorKeys($response));
        $this->assertSame($before, $details());

        // El mismo detalle dos veces
        $stored = ['id' => $this->curve->id] + $curve('NACIONAL', 7);
        $response = $this->save(['id' => $this->order->id, 'production_order_details' => [$stored, ['destination' => 'MEDELLIN'] + $stored]]);
        $response->assertStatus(422);
        $this->assertContains('production_order_details.1.id', $this->errorKeys($response));

        // Sin repetidos, dos destinos distintos se guardan
        $this->save(['id' => $this->order->id, 'production_order_details' => [$curve('MEDELLIN', 5)]])->assertStatus(200);
        $this->assertSame($before + 1, $details());
    }

    public function test_a_stored_detail_keeps_its_type_its_destination_and_its_process(): void
    {
        $sizes = [['size_id' => $this->sizes[1]->id, 'quantity' => 5]];
        $date = $this->storeDate($this->order, $this->first_process, self::FUTURE);
        $save = fn (array $detail) => $this->save(['id' => $this->order->id, 'production_order_details' => [$detail]]);

        // La fila de la tela no se vuelve una curva
        $response = $save(['id' => $this->fabric_detail->id, 'model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'MEDELLIN', 'sizes' => $sizes]);
        $response->assertStatus(422);
        $this->assertContains('production_order_details.0.id', $this->errorKeys($response));
        $this->assertSame(Supply::class, $this->fabric_detail->fresh()->model_type);
        $this->assertSame($this->fabric->id, (int) $this->order->fresh()->fabric->model_id);

        // La curva de un destino no se muda a otro
        $response = $save(['id' => $this->curve->id, 'model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'MEDELLIN', 'sizes' => $sizes]);
        $response->assertStatus(422);
        $this->assertContains('production_order_details.0.id', $this->errorKeys($response));
        $this->assertSame('NACIONAL', $this->curve->fresh()->destination);

        // La fecha de un proceso no pasa a otro
        $response = $save(['id' => $date->id, 'model_type' => Process::class, 'model_id' => $this->second_process->id, 'destination' => null, 'settings' => ['date' => self::FUTURE]]);
        $response->assertStatus(422);
        $this->assertContains('production_order_details.0.id', $this->errorKeys($response));
        $this->assertSame($this->first_process->id, (int) $date->fresh()->model_id);

        // La misma fila con su tipo y su destino sí se edita
        $save(['id' => $this->curve->id, 'model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'NACIONAL', 'sizes' => $sizes])->assertStatus(200);
    }

    public function test_a_lot_without_fabric_takes_only_one_fabric_in_the_same_request(): void
    {
        $this->fabric_detail->delete();
        $this->assertNull($this->order->fresh()->fabric);

        $fabric = fn (Supply $supply) => ['id' => null, 'model_type' => Supply::class, 'model_id' => $supply->id];
        $rows = fn () => ProductionOrderDetail::where('production_order_id', $this->order->id)->where('model_type', Supply::class)->count();

        foreach ([[$this->fabric, $this->second_fabric], [$this->fabric, $this->fabric]] as $pair) {
            $response = $this->save(['id' => $this->order->id, 'production_order_details' => [$fabric($pair[0]), $fabric($pair[1])]]);
            $response->assertStatus(422);
            $this->assertContains('fabric_id', $this->errorKeys($response));
            $this->assertSame(0, $rows());
        }

        // Al crear tampoco
        $new_product = $this->make('Product', ['code' => 'ZTMN'.random_int(100, 999), 'trademark_id' => $this->product->trademark_id, 'subcategory_id' => $this->product->subcategory_id]);
        $new_sheet = $this->sheet($new_product);
        $response = $this->save(['id' => null, 'technical_sheet_id' => $new_sheet->id, 'cut' => 'A', 'status' => ProductionOrder::PENDING, 'production_place' => 'BLESS', 'priority' => 3, 'color_id' => $this->colors[1]->id, 'production_order_details' => [
            $fabric($this->fabric),
            $fabric($this->second_fabric),
            ['id' => null, 'model_type' => Product::class, 'model_id' => $new_product->id, 'destination' => 'NACIONAL', 'sizes' => [['size_id' => $this->sizes[1]->id, 'quantity' => 10]]],
        ]]);
        $response->assertStatus(422);
        $this->assertContains('fabric_id', $this->errorKeys($response));
        $this->assertSame(0, ProductionOrder::where('technical_sheet_id', $new_sheet->id)->count());

        // Una sola sí
        $this->save(['id' => $this->order->id, 'production_order_details' => [$fabric($this->fabric)]])->assertStatus(200);
        $this->assertSame(1, $rows());
    }

    public function test_the_curve_only_takes_sizes_of_the_trademark_or_the_ones_the_lot_already_has(): void
    {
        $curve = fn (ProductionOrderDetail $detail, array $sizes) => ['id' => $this->order->id, 'production_order_details' => [
            ['id' => $detail->id, 'model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => $detail->destination, 'sizes' => $sizes],
        ]];
        $outside = ['size_id' => $this->sizes[3]->id, 'quantity' => 4];

        // Una talla que no es de la marca
        $response = $this->save($curve($this->curve, [$outside]));
        $response->assertStatus(422);
        $this->assertSame('Hay tallas que no son de la marca.', $this->errorOf($response, 'curve.NACIONAL'));
        $this->assertArrayNotHasKey($this->sizes[3]->id, $this->curveQuantities());

        // Al crear tampoco
        $new_product = $this->make('Product', ['code' => 'ZTMN'.random_int(100, 999), 'trademark_id' => $this->product->trademark_id, 'subcategory_id' => $this->product->subcategory_id]);
        $new_sheet = $this->sheet($new_product);
        $response = $this->save(['id' => null, 'technical_sheet_id' => $new_sheet->id, 'cut' => 'A', 'status' => ProductionOrder::PENDING, 'production_place' => 'BLESS', 'priority' => 3, 'color_id' => $this->colors[1]->id, 'production_order_details' => [
            ['id' => null, 'model_type' => Supply::class, 'model_id' => $this->fabric->id],
            ['id' => null, 'model_type' => Product::class, 'model_id' => $new_product->id, 'destination' => 'NACIONAL', 'sizes' => [$outside]],
        ]]);
        $response->assertStatus(422);
        $this->assertContains('curve.NACIONAL', $this->errorKeys($response));

        // Editar un lote desde Fichas sigue la misma regla (crear desde Fichas y la transformación no revisan los detalles
        // mientras falten los datos básicos, así que aquí no se ejercitan)
        $key = 'production_order_details.'.Product::class.'.NACIONAL.model_id';
        $update = fn (array $sizes) => $this->actingAs($this->makeUser(['technical_sheets.production_orders.update']), 'sanctum')
            ->putJson('/api/technical_sheets/production_orders/update/'.$this->order->id, ['production_order_details' => [['model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'NACIONAL', 'sizes' => $sizes]]])
            ->json('errors')[$key] ?? [];

        $this->assertContains('Hay tallas que no son de la marca.', $update([$outside]));
        $this->assertNotContains('Hay tallas que no son de la marca.', $update([['size_id' => $this->sizes[1]->id, 'quantity' => 4]]));

        // La que el lote ya tiene se conserva y se edita, aunque la marca ya no la maneje
        $this->make('ProductionOrderDetailQuantities', ['production_order_detail_id' => $this->curve->id, 'size_id' => $this->sizes[3]->id, 'quantity' => 2]);
        $this->save($curve($this->curve, [['size_id' => $this->sizes[3]->id, 'quantity' => 6]]))->assertStatus(200);
        $this->assertSame(6, $this->curveQuantities()[$this->sizes[3]->id]);
    }

    public function test_the_reassignment_link_is_not_accepted_as_a_detail(): void
    {
        $other = $this->order($this->sheet, 'Y', ProductionOrder::CANCELLED);
        $links = fn () => ProductionOrderDetail::where('production_order_id', $this->order->id)->where('model_type', ProductionOrder::class)->count();

        $response = $this->save(['id' => $this->order->id, 'production_order_details' => [
            ['id' => null, 'model_type' => ProductionOrder::class, 'model_id' => $other->id, 'destination' => null],
        ]]);

        $response->assertStatus(422);
        $this->assertContains('production_order_details.0.model_type', $this->errorKeys($response));
        $this->assertSame(0, $links());
    }

    public function test_the_screens_receive_the_letter_of_the_next_lot(): void
    {
        $this->order($this->sheet, 'D', ProductionOrder::PENDING)->delete();

        $list = $this->actingAs($this->makeUser(['technical_sheets.production_orders.all']), 'sanctum')
            ->getJson('/api/technical_sheets/production_orders/all/'.$this->sheet->id)->assertStatus(200);
        $this->assertSame('E', $list->json('data.meta.next_cut'), 'A guardado y D eliminado: toca E');

        $management = $this->actingAs($this->makeUser(['management.production.find', 'management.collections.find', 'collections.find']), 'sanctum')
            ->getJson('/api/management/production/find/'.$this->sheet->collection_id.'?trademark_id='.$this->product->trademark_id);
        $management->assertStatus(200);
        $this->assertSame('E', collect($management->json('data.collection.technical_sheets'))->firstWhere('id', $this->sheet->id)['next_cut'] ?? null);
    }

    public function test_the_schedule_receives_only_what_it_paints(): void
    {
        $this->actingAs($this->makeUser(['technical_sheets.production_orders.all']), 'sanctum');
        $this->storeDate($this->order, $this->first_process, '2037-06-20');
        $this->storeDate($this->order, $this->second_process, '2037-08-15');
        $typology = $this->make('Typology', ['name' => 'ZTEST TIPOLOGIA CP', 'description' => 'ZTEST', 'settings' => ['code' => '1']]);
        TechnicalSheetDetail::where('technical_sheet_id', $this->sheet->id)->where('model_id', $this->first_process->id)->first()->typology()->sync([$typology->id]);
        $other = $this->order($this->sheet, 'B', ProductionOrder::APPROVED);
        $this->storeDate($other, $this->first_process, '2037-09-01');
        $cancelled = $this->order($this->sheet, 'C', ProductionOrder::CANCELLED);
        $this->storeDate($cancelled, $this->first_process, '2037-06-21');

        $schedule = fn (array $params) => $this->getJson('/api/technical_sheets/production_orders/all?'.http_build_query($params + ['with_typologies' => 1]));

        $response = $schedule(['start_date' => '2037-06-01', 'end_date' => '2037-06-30'])->assertOk();
        $lot = collect($response->json('data.production_orders'))->firstWhere('id', $this->order->id);

        $this->assertNotNull($lot, 'el lote con un proceso en el rango');
        $this->assertNull(collect($response->json('data.production_orders'))->firstWhere('id', $other->id), 'el lote programado fuera del rango no viene');
        $this->assertNull(collect($response->json('data.production_orders'))->firstWhere('id', $cancelled->id), 'un lote cancelado con fecha en el rango no viene');
        $this->assertEqualsCanonicalizing(['id', 'technical_sheet_id', 'cut', 'production_place', 'status', 'technical_sheet', 'production_order_details'], array_keys($lot));
        $this->assertSame($this->product->code, $lot['technical_sheet']['product']['code']);
        $this->assertSame($this->sheet->garment_type_id, $lot['technical_sheet']['garment_type']['id']);
        $this->assertSame([[$this->first_process->id, $typology->id]], collect($lot['technical_sheet']['technical_sheet_details_processes'])->map(fn ($detail) => [$detail['model_id'], $detail['typology'][0]['id']])->all(), 'solo los procesos con tipología');

        $details = collect($lot['production_order_details']);
        $this->assertEqualsCanonicalizing(['2037-06-20', '2037-08-15'], $details->where('model_type', Process::class)->pluck('settings.date')->all(), 'todas las fechas del lote');
        $this->assertSame(20, $details->where('model_type', Product::class)->flatMap(fn ($detail) => $detail['production_order_detail_quantities'])->sum('quantity'), 'la curva con sus cantidades');
        $this->assertSame(0, $details->where('model_type', Supply::class)->count(), 'la tela no viene');

        // Un rango de años responde, y el filtro de proceso se respeta
        $this->assertCount(2, collect($schedule(['start_date' => '2037-01-01', 'end_date' => '2039-12-31'])->assertOk()->json('data.production_orders'))->whereIn('id', [$this->order->id, $other->id]));
        $by_process = collect($schedule(['start_date' => '2037-01-01', 'end_date' => '2039-12-31', 'processes_id' => [$this->second_process->id]])->assertOk()->json('data.production_orders'));
        $this->assertNotNull($by_process->firstWhere('id', $this->order->id));
        $this->assertNull($by_process->firstWhere('id', $other->id));

        // El listado normal sigue completo
        $normal = $this->getJson('/api/technical_sheets/production_orders/all?'.http_build_query(['start_date' => '2037-06-01', 'end_date' => '2037-06-30']))->assertOk();
        $this->assertArrayHasKey('fabric', collect($normal->json('data.production_orders'))->firstWhere('id', $this->order->id));
    }

    public function test_a_date_sent_as_a_list_is_rejected_when_listing(): void
    {
        $this->actingAs($this->makeUser(['technical_sheets.production_orders.all']), 'sanctum');

        $all = fn (array $params) => $this->getJson('/api/technical_sheets/production_orders/all?'.http_build_query($params));

        $all(['start_date' => ['1'], 'end_date' => '2037-06-30'])->assertStatus(422)->assertJsonValidationErrors(['start_date'])->assertJsonMissingValidationErrors(['end_date']);
        $all(['start_date' => '2037-06-01', 'end_date' => ['1']])->assertStatus(422)->assertJsonValidationErrors(['end_date']);
        $all(['start_date' => '2037-06-30', 'end_date' => '2037-06-01'])->assertStatus(422)->assertJsonValidationErrors(['end_date']);
        $all(['start_date' => '2037-06-01', 'end_date' => '2037-06-30'])->assertOk();
    }

    public function test_creating_still_requires_everything(): void
    {
        $response = $this->save([]);

        $response->assertStatus(422);

        foreach (['technical_sheet_id', 'cut', 'status', 'production_place', 'priority', 'color_id', 'production_order_details'] as $field) {
            $this->assertContains($field, $this->errorKeys($response), "al crear, {$field} es obligatorio");
        }

        $this->assertSame('Debes ingresar la tela y la curva del lote.', $this->errorOf($response, 'production_order_details'));
        $this->assertSame('Debes ingresar la tela y la curva del lote.', $this->errorOf($this->save(['production_order_details' => []]), 'production_order_details'));

        $new_product = $this->make('Product', ['code' => 'ZTMN'.random_int(100, 999), 'trademark_id' => $this->product->trademark_id, 'subcategory_id' => $this->product->subcategory_id]);
        $new_sheet = $this->sheet($new_product);
        $without = $this->save(['technical_sheet_id' => $new_sheet->id, 'cut' => 'A', 'status' => ProductionOrder::PENDING, 'production_place' => 'BLESS', 'priority' => 3, 'color_id' => $this->colors[1]->id, 'production_order_details' => [
            $this->processDetail($this->first_process, self::FUTURE),
        ]]);

        $this->assertContains('fabric_id', $this->errorKeys($without), 'un lote nuevo necesita tela');
        $this->assertContains('curve', $this->errorKeys($without), 'y curva');
    }

    public function test_a_valid_lot_is_created_with_everything(): void
    {
        $new_product = $this->make('Product', ['code' => 'ZTMN'.random_int(100, 999), 'trademark_id' => $this->product->trademark_id, 'subcategory_id' => $this->product->subcategory_id]);
        $new_sheet = $this->sheet($new_product);

        $response = $this->save(['id' => null, 'technical_sheet_id' => $new_sheet->id, 'cut' => 'A', 'status' => ProductionOrder::PENDING, 'production_place' => 'BLESS', 'priority' => 3, 'color_id' => $this->colors[1]->id, 'production_order_details' => [
            ['id' => null, 'model_type' => Supply::class, 'model_id' => $this->fabric->id],
            ['id' => null, 'model_type' => Product::class, 'model_id' => $new_product->id, 'destination' => 'NACIONAL', 'sizes' => [['size_id' => $this->sizes[1]->id, 'quantity' => 10]]],
        ]]);

        $response->assertStatus(201);
        $order = ProductionOrder::find($response->json('data.production_order.id'));
        $this->assertSame($this->colors[1]->id, $order->color()->first()->id);
        $this->assertSame(10, (int) $order->production_order_details()->where('model_type', Product::class)->first()->production_order_detail_quantities()->first()->quantity);
    }

    public function test_the_audit_records_only_what_changed(): void
    {
        $this->save(['id' => $this->order->id, 'status' => ProductionOrder::PENDING, 'production_place' => 'BLESS'])->assertStatus(200);

        $audit = $this->order->audits()->where('event', 'updated')->latest('id')->first();

        $this->assertSame(['status'], array_keys($audit->getModified()), 'el lugar no cambió y no se audita');

        $this->save(['id' => $this->order->id, 'color_id' => $this->colors[2]->id])->assertStatus(200);
        $this->assertTrue($this->order->audits()->where('event', 'sync')->exists(), 'el cambio de color queda auditado');
    }

    public function test_the_response_is_the_whole_updated_lot(): void
    {
        $response = $this->save(['id' => $this->order->id, 'priority' => 4])->assertStatus(200);

        $this->assertSame(4, (int) $response->json('data.production_order.priority'));
        $this->assertSame($this->colors[1]->id, $response->json('data.production_order.color.0.id'));
        $this->assertSame($this->fabric->id, (int) $response->json('data.production_order.fabric.model_id'));
        $this->assertCount(2, $response->json('data.production_order.production_order_details'));
        $this->assertFalse($response->json('data.production_order.in_traceability'));
    }
}
