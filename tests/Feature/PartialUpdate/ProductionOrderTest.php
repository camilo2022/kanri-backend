<?php

namespace Tests\Feature\PartialUpdate;

use App\Models\Color;
use App\Models\Piece;
use App\Models\Process;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\Size;
use App\Models\Supplier;
use App\Models\Supply;
use App\Models\SupplyType;
use App\Models\TechnicalSheet;
use App\Services\ProductionOrderCurveService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Órdenes de producción, etapa 1 (escalares y relaciones): todo es opcional, la ficha no se cambia, `production_order_details` es un
 * bloque (ausente = intacto, presente = completo) y las revisiones cruzadas (lote único, lugar y proveedor, tela y color) usan lo
 * que la orden tendría.
 */
class ProductionOrderTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private TechnicalSheet $sheet;

    private ProductionOrder $order;

    private ProductionOrder $other;

    private Supply $fabric;

    private Supply $second_fabric;

    /** @var array<int, Color> */
    private array $colors = [];

    /** @var array<int, Size> */
    private array $sizes = [];

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        Storage::fake('public');

        foreach ([1, 2, 3] as $n) {
            $this->colors[$n] = $this->make('Color', ['name' => 'ZTEST COLOR '.$n, 'description' => 'ZTEST', 'settings' => ['code' => 'ZT'.$n]]);
            $this->sizes[$n] = $this->make('Size', ['name' => 'ZTEST TALLA '.$n, 'description' => 'ZTEST', 'settings' => ['finished_product' => true]]);
        }

        $type = $this->make('SupplyType', ['name' => 'ZTEST TELA TIPO', 'description' => 'ZTEST', 'settings' => ['has_supplies' => true, 'in_technical_sheet' => false, 'in_production_order' => true, 'paragraph' => 'fabric', 'form' => []]]);
        $this->fabric = $this->fabric('ZTEST TELA UNO', $type, [1, 2]);
        $this->second_fabric = $this->fabric('ZTEST TELA DOS', $type, [3]);

        $this->product = $this->make('Product', [
            'code' => 'ZTOP'.random_int(100, 999),
            'trademark_id' => $this->catalog('Trademark', 'ZTEST MARCA OP'),
            'subcategory_id' => $this->catalog('Subcategory', 'ZTEST SUBCATEGORIA OP'),
        ]);

        $this->sheet = $this->make('TechnicalSheet', [
            'product_id' => $this->product->id,
            'collection_id' => $this->catalog('Collection', 'ZTEST COLECCION'),
            'garment_type_id' => $this->catalog('GarmentType', 'ZTEST TIPO PRENDA'),
            'wash_tone_id' => $this->catalog('WashTone', 'ZTEST TONO'),
            'boot_type_id' => $this->catalog('BootType', 'ZTEST BOTA'),
            'status' => TechnicalSheet::APPROVED,
        ]);

        $this->order = $this->order($this->sheet, 'A', 'ZT0000001');
        $this->other = $this->order($this->sheet, 'B', 'ZT0000002');

        $detail = $this->make('ProductionOrderDetail', ['production_order_id' => $this->order->id, 'model_type' => Supply::class, 'model_id' => $this->fabric->id]);
        $this->make('ProductionOrderDetailQuantities', ['production_order_detail_id' => $detail->id, 'size_id' => $this->sizes[1]->id, 'quantity' => 10]);

        $curve = $this->make('ProductionOrderDetail', ['production_order_id' => $this->order->id, 'model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'NACIONAL']);
        $this->make('ProductionOrderDetailQuantities', ['production_order_detail_id' => $curve->id, 'size_id' => $this->sizes[1]->id, 'quantity' => 12]);
        $this->make('ProductionOrderDetailQuantities', ['production_order_detail_id' => $curve->id, 'size_id' => $this->sizes[2]->id, 'quantity' => 8]);
    }

    private function fabric(string $name, SupplyType $type, array $colors): Supply
    {
        $supply = $this->make('Supply', ['name' => $name, 'description' => 'ZTEST', 'settings' => ['values' => []]]);
        $supply->supply_type()->sync([$type->id]);
        $supply->related(Color::class)->sync(array_map(fn ($n) => $this->colors[$n]->id, $colors));

        return $supply;
    }

    private function order(TechnicalSheet $sheet, string $cut, string $consecutive): ProductionOrder
    {
        $order = $this->make('ProductionOrder', [
            'uuid' => (string) Str::uuid(),
            'technical_sheet_id' => $sheet->id,
            'consecutive' => $consecutive,
            'production_place' => 'BLESS',
            'efficiency' => 85,
            'cut' => $cut,
            'width' => 1.6,
            'pocket_fabric' => false,
            'observation' => 'ZTEST',
            'settings' => [['large' => '4.66', 'quantity' => '8'], ['large' => '3.41', 'quantity' => '20']],
            'status' => ProductionOrder::PENDING,
        ]);
        $order->color()->sync([$this->colors[1]->id]);

        return $order;
    }

    private function edit(array $data, ?ProductionOrder $order = null)
    {
        return $this->putJson($this->updateUri('ProductionOrder', $order ?? $this->order), $data);
    }

    private function details(ProductionOrder $order): array
    {
        return ProductionOrderDetail::with('production_order_detail_quantities')->where('production_order_id', $order->id)->orderBy('id')->get()
            ->map(fn ($detail) => [$detail->model_type, $detail->model_id, $detail->destination, $detail->production_order_detail_quantities->sortBy('size_id')->map(fn ($q) => $q->size_id.':'.$q->quantity)->implode(',')])
            ->all();
    }

    private function attributes(ProductionOrder $order): array
    {
        $attributes = $order->fresh()->getAttributes();
        unset($attributes['updated_at']);

        return $attributes;
    }

    private function supplier(): Supplier
    {
        $supplier = Supplier::first();

        return $supplier ?? $this->make('Supplier', []);
    }

    public function test_an_order_cannot_be_approved_while_its_technical_sheet_is_pending(): void
    {
        $this->actingAsUpdater('ProductionOrder');

        $this->sheet->forceFill(['status' => TechnicalSheet::PENDING])->save();

        $response = $this->edit(['status' => ProductionOrder::APPROVED]);

        $response->assertStatus(422)->assertJsonValidationErrors(['status']);
        $this->assertSame('No se puede aprobar el lote: su ficha técnica está Pendiente. Debe estar En revisión o Aprobado.', $response->json('errors.status.0'));
        $this->assertSame(ProductionOrder::PENDING, $this->order->fresh()->status);

        $this->sheet->forceFill(['status' => TechnicalSheet::REVIEW])->save();
        $this->edit(['status' => ProductionOrder::APPROVED])->assertOk();
        $this->assertSame(ProductionOrder::APPROVED, $this->order->fresh()->status);
    }

    public function test_each_scalar_changes_alone_and_the_details_stay(): void
    {
        $this->actingAsUpdater('ProductionOrder');
        $details = $this->details($this->order);

        foreach ([['efficiency', 90], ['width', 1.8], ['observation', 'ZTEST NUEVA'], ['pocket_fabric', true], ['status', ProductionOrder::APPROVED]] as [$field, $value]) {
            $before = $this->attributes($this->order);

            $this->edit([$field => $value])->assertOk();

            $this->assertSame([$field], array_keys(array_diff_assoc($this->attributes($this->order), $before)), "Orden: al enviar solo {$field}");
        }

        $this->assertSame($details, $this->details($this->order));
        $this->assertSame([$this->colors[1]->id], $this->order->color()->pluck('subitems.id')->all());
    }

    public function test_the_technical_sheet_is_taken_from_the_saved_one(): void
    {
        $this->actingAsUpdater('ProductionOrder');
        $second = $this->make('TechnicalSheet', [
            'product_id' => $this->make('Product', ['code' => 'ZTOQ'.random_int(100, 999), 'trademark_id' => $this->product->trademark_id, 'subcategory_id' => $this->product->subcategory_id])->id,
            'collection_id' => $this->sheet->collection_id,
            'garment_type_id' => $this->sheet->garment_type_id,
            'wash_tone_id' => $this->sheet->wash_tone_id,
            'boot_type_id' => $this->sheet->boot_type_id,
        ]);

        $this->edit(['technical_sheet_id' => $second->id, 'observation' => 'ZTEST OTRA'])->assertOk();
        $this->assertSame($this->sheet->id, $this->order->fresh()->technical_sheet_id);

        $this->edit(['technical_sheet_id' => $second->id])->assertStatus(422)->assertJsonValidationErrors(['fields']);
    }

    public function test_the_cut_of_a_stored_lot_does_not_change(): void
    {
        $this->actingAsUpdater('ProductionOrder');

        $this->edit(['cut' => 'a'])->assertStatus(422)->assertJsonValidationErrors(['cut']);

        foreach (['B', 'C', 'Z'] as $cut) {
            $response = $this->edit(['cut' => $cut]);
            $response->assertStatus(422);
            $this->assertSame('No se puede cambiar la letra de un lote.', $response->json('errors.cut.0'));
        }

        // La misma letra que ya tiene se acepta: la pantalla la reenvía
        $this->edit(['cut' => 'A', 'efficiency' => 90])->assertOk();
        $this->assertSame('A', $this->order->fresh()->cut);
    }

    public function test_status_rules_only_apply_when_it_is_sent(): void
    {
        $this->actingAsUpdater('ProductionOrder');

        $this->edit(['status' => ProductionOrder::CANCELLED])->assertOk();
        $this->edit(['observation' => 'ZTEST CANCELADA'])->assertOk();
        $this->assertSame(ProductionOrder::CANCELLED, $this->order->fresh()->status);

        $this->edit(['status' => ProductionOrder::PENDING])->assertStatus(422)->assertJsonValidationErrors(['status']);
        $this->assertSame(ProductionOrder::CANCELLED, $this->order->fresh()->status);
    }

    public function test_production_place_and_supplier_go_as_a_pair(): void
    {
        $this->actingAsUpdater('ProductionOrder');
        $supplier = $this->supplier();

        $this->edit(['production_place' => 'SATELITE'])->assertStatus(422)->assertJsonValidationErrors(['supplier_id' => 'Debes elegir el satélite.']);
        $this->edit(['supplier_id' => $supplier->id])->assertStatus(422)->assertJsonValidationErrors(['supplier_id']);
        $this->edit(['production_place' => 'BLESS', 'supplier_id' => $supplier->id])->assertStatus(422)->assertJsonValidationErrors(['supplier_id']);

        $this->edit(['production_place' => 'SATELITE', 'supplier_id' => $supplier->id])->assertOk();
        $this->assertSame($supplier->id, $this->order->fresh()->supplier_id);

        $this->edit(['observation' => 'ZTEST CON SATELITE'])->assertOk();
        $this->assertSame($supplier->id, $this->order->fresh()->supplier_id);

        $this->edit(['production_place' => 'BLESS'])->assertOk();
        $this->assertNull($this->order->fresh()->supplier_id);
        $this->assertSame('BLESS', $this->order->fresh()->production_place);
    }

    public function test_the_trace_lines_replace_complete_and_cannot_be_emptied(): void
    {
        $this->actingAsUpdater('ProductionOrder');

        $this->edit(['observation' => 'ZTEST SIN LINEAS'])->assertOk();
        $this->assertCount(2, $this->order->fresh()->settings);

        $this->edit(['settings' => []])->assertStatus(422)->assertJsonValidationErrors(['settings']);
        $this->edit(['settings' => [['large' => 5, 'quantity' => 4], ['large' => 6, 'quantity' => 4]]])->assertStatus(422);

        $this->edit(['settings' => [['large' => 5, 'quantity' => 4]]])->assertOk();
        $this->assertCount(1, $this->order->fresh()->settings);
        $this->edit(['settings' => [['large' => '5.0', 'quantity' => '4']]])->assertStatus(422)->assertJsonValidationErrors(['fields']);
    }

    public function test_the_color_must_belong_to_the_fabric(): void
    {
        $this->actingAsUpdater('ProductionOrder');

        $this->edit(['color_id' => $this->colors[3]->id])->assertStatus(422)->assertJsonValidationErrors(['color_id']);
        $this->edit(['color_id' => $this->colors[2]->id])->assertOk();
        $this->assertSame([$this->colors[2]->id], $this->order->color()->pluck('subitems.id')->all());
        $this->assertSame($this->fabric->id, (int) $this->order->fresh()->fabric->model_id);
    }

    public function test_ids_sent_as_lists_are_rejected_when_editing_and_creating(): void
    {
        $this->actingAsUpdater('ProductionOrder');

        foreach (['color_id' => [$this->colors[2]->id], 'fabric_id' => [$this->second_fabric->id], 'supplier_id' => [$this->supplier()->id]] as $field => $value) {
            $response = $this->edit([$field => $value]);
            $response->assertStatus(422);
            $this->assertSame([$field], array_keys($response->json('errors')), "{$field} como lista");
        }

        $this->assertSame([$this->colors[1]->id], $this->order->color()->pluck('subitems.id')->all());

        $this->actingAs($this->makeUser(['technical_sheets.production_orders.store']), 'sanctum');
        $response = $this->postJson('/api/technical_sheets/production_orders/store', [
            'technical_sheet_id' => [$this->sheet->id], 'fabric_id' => [$this->fabric->id], 'color_id' => [$this->colors[1]->id], 'supplier_id' => [$this->supplier()->id],
        ]);
        $response->assertStatus(422)->assertJsonValidationErrors(['technical_sheet_id', 'fabric_id', 'color_id', 'supplier_id']);
        $this->assertSame(2, ProductionOrder::where('technical_sheet_id', $this->sheet->id)->count());
    }

    public function test_changing_the_fabric_needs_its_detail_in_the_same_request(): void
    {
        $this->actingAsUpdater('ProductionOrder');

        $this->edit(['fabric_id' => $this->fabric->id, 'observation' => 'ZTEST MISMA TELA'])->assertOk();

        $this->edit(['fabric_id' => $this->second_fabric->id, 'color_id' => $this->colors[3]->id])->assertStatus(422)->assertJsonValidationErrors(['fabric_id']);
        $this->assertSame($this->fabric->id, (int) $this->order->fresh()->fabric->model_id);

        $this->edit(['fabric_id' => $this->second_fabric->id])->assertStatus(422)->assertJsonValidationErrors(['fabric_id', 'color_id']);
    }

    public function test_changing_the_fabric_with_its_detail_moves_the_quantities(): void
    {
        $this->actingAsUpdater('ProductionOrder');
        $quantity = $this->order->production_order_details()->where('model_type', Supply::class)->first()->production_order_detail_quantities()->first();
        $original_detail_id = $quantity->production_order_detail_id;

        $this->edit([
            'fabric_id' => $this->second_fabric->id,
            'color_id' => $this->colors[3]->id,
            'production_order_details' => [
                ['model_type' => Supply::class, 'model_id' => $this->second_fabric->id, 'destination' => null, 'rows' => [['id' => 1, 'sizes' => [['id' => $quantity->id, 'size_id' => $this->sizes[1]->id, 'quantity' => 10]]]]],
                ['model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'NACIONAL', 'sizes' => [['size_id' => $this->sizes[1]->id, 'quantity' => 12], ['size_id' => $this->sizes[2]->id, 'quantity' => 8]]],
            ],
        ])->assertOk();

        $fabric_details = app(ProductionOrderCurveService::class)->fabricDetails($this->order->id);

        $this->assertCount(1, $fabric_details);
        $this->assertSame($this->second_fabric->id, (int) $fabric_details->first()->model_id);
        $this->assertSame($original_detail_id, $fabric_details->first()->id);
        $this->assertSame([$quantity->id], $fabric_details->first()->production_order_detail_quantities()->pluck('id')->all());
        $this->assertSame($this->second_fabric->id, (int) $this->order->fresh()->fabric->model_id);
        $this->assertSame([$this->colors[3]->id], $this->order->color()->pluck('subitems.id')->all());
    }

    public function test_a_fabric_detail_with_movements_is_not_reused_and_a_new_one_is_created(): void
    {
        $this->actingAsUpdater('ProductionOrder');
        $detail = $this->order->production_order_details()->where('model_type', Supply::class)->first();
        $quantity = $detail->production_order_detail_quantities()->first();
        $process = $this->make('Process', ['name' => 'ZTEST PROCESO TELA', 'description' => 'ZTEST', 'settings' => ['subprocesses' => false, 'in_technical_sheet' => true, 'in_production_order' => false, 'color' => null, 'any_workstation' => false, 'reprocesses' => false, 'holding' => false]]);
        $this->make('Movement', ['model_type' => Process::class, 'model_id' => $process->id, 'production_order_detail_id' => $detail->id]);

        $this->edit([
            'fabric_id' => $this->second_fabric->id,
            'color_id' => $this->colors[3]->id,
            'production_order_details' => [
                ['model_type' => Supply::class, 'model_id' => $this->second_fabric->id, 'destination' => null, 'rows' => [['id' => 1, 'sizes' => [['id' => $quantity->id, 'size_id' => $this->sizes[1]->id, 'quantity' => 10]]]]],
                ['model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'NACIONAL', 'sizes' => [['size_id' => $this->sizes[1]->id, 'quantity' => 12], ['size_id' => $this->sizes[2]->id, 'quantity' => 8]]],
            ],
        ])->assertOk();

        $this->assertSame((int) $this->fabric->id, (int) $detail->fresh()->model_id);
        $this->assertCount(2, app(ProductionOrderCurveService::class)->fabricDetails($this->order->id));
    }

    private function duplicatedFabric(ProductionOrder $order, bool $with_quantities = false): ProductionOrderDetail
    {
        $detail = $this->make('ProductionOrderDetail', ['production_order_id' => $order->id, 'model_type' => Supply::class, 'model_id' => $this->second_fabric->id]);

        if ($with_quantities) {
            $this->make('ProductionOrderDetailQuantities', ['production_order_detail_id' => $detail->id, 'size_id' => $this->sizes[2]->id, 'quantity' => 5]);
        }

        return $detail;
    }

    public function test_the_cleaning_command_only_deletes_the_empty_detail_when_the_other_has_the_quantities(): void
    {
        $empty = $this->duplicatedFabric($this->order);

        $this->artisan('production-orders:clean-fabric-details', ['--dry-run' => true])->expectsOutputToContain('Se borraría')->assertSuccessful();
        $this->assertTrue(ProductionOrderDetail::whereKey($empty->id)->exists());

        $this->artisan('production-orders:clean-fabric-details')->expectsOutputToContain('Borrado')->assertSuccessful();
        $this->assertFalse(ProductionOrderDetail::whereKey($empty->id)->exists());
        $this->assertSame($this->fabric->id, (int) $this->order->fresh()->fabric->model_id);
        $this->assertCount(1, $this->order->production_order_details()->where('model_type', Supply::class)->get());
    }

    public function test_the_cleaning_command_lists_the_ambiguous_cases_without_touching_them(): void
    {
        $both = $this->duplicatedFabric($this->order, true);

        $empty_with_movement = $this->duplicatedFabric($this->other);
        $this->fabricWithQuantities($this->other);
        $process = $this->make('Process', ['name' => 'ZTEST PROCESO LIMPIEZA', 'description' => 'ZTEST', 'settings' => ['subprocesses' => false, 'in_technical_sheet' => true, 'in_production_order' => false, 'color' => null, 'any_workstation' => false, 'reprocesses' => false, 'holding' => false]]);
        $this->make('Movement', ['model_type' => Process::class, 'model_id' => $process->id, 'production_order_detail_id' => $empty_with_movement->id]);

        $this->artisan('production-orders:clean-fabric-details')->expectsOutputToContain('Casos que no se tocaron: 2')->assertSuccessful();

        $this->assertTrue(ProductionOrderDetail::whereKey($both->id)->exists());
        $this->assertTrue(ProductionOrderDetail::whereKey($empty_with_movement->id)->exists());
    }

    private function fabricWithQuantities(ProductionOrder $order): ProductionOrderDetail
    {
        $detail = $this->make('ProductionOrderDetail', ['production_order_id' => $order->id, 'model_type' => Supply::class, 'model_id' => $this->fabric->id]);
        $this->make('ProductionOrderDetailQuantities', ['production_order_detail_id' => $detail->id, 'size_id' => $this->sizes[1]->id, 'quantity' => 3]);

        return $detail;
    }

    public function test_the_details_block_is_complete_when_it_is_sent(): void
    {
        $this->actingAsUpdater('ProductionOrder');
        $before = $this->details($this->order);

        $this->edit(['observation' => 'ZTEST SIN DETALLES'])->assertOk();
        $this->assertSame($before, $this->details($this->order));

        $quantity = $this->order->production_order_details()->where('model_type', Supply::class)->first()->production_order_detail_quantities()->first();

        $this->edit(['production_order_details' => [
            ['model_type' => Supply::class, 'model_id' => $this->fabric->id, 'destination' => null, 'rows' => [['id' => 1, 'sizes' => [['id' => $quantity->id, 'size_id' => $this->sizes[1]->id, 'quantity' => 10]]]]],
            ['model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'NACIONAL', 'sizes' => [['size_id' => $this->sizes[1]->id, 'quantity' => 15], ['size_id' => $this->sizes[2]->id, 'quantity' => 8]]],
        ]])->assertOk();

        $curve = collect($this->details($this->order))->firstWhere(0, Product::class);
        $this->assertSame('1:15,2:8', str_replace([$this->sizes[1]->id, $this->sizes[2]->id], ['1', '2'], $curve[3]));
    }

    public function test_a_started_lot_accepts_scalars_but_not_status_cut_or_curve(): void
    {
        $this->actingAsUpdater('ProductionOrder');
        $detail = $this->order->production_order_details()->where('model_type', Product::class)->first();
        $process = $this->make('Process', ['name' => 'ZTEST PROCESO OP', 'description' => 'ZTEST', 'settings' => ['subprocesses' => false, 'in_technical_sheet' => true, 'in_production_order' => false, 'color' => null, 'any_workstation' => false, 'reprocesses' => false, 'holding' => false]]);
        $this->make('Movement', ['model_type' => Process::class, 'model_id' => $process->id, 'production_order_detail_id' => $detail->id]);

        $this->edit(['observation' => 'ZTEST EMPEZADO', 'efficiency' => 88])->assertOk();

        $this->edit(['status' => ProductionOrder::APPROVED])->assertStatus(422)->assertJsonValidationErrors(['status']);
        $this->edit(['cut' => 'D'])->assertStatus(422)->assertJsonValidationErrors(['cut']);
        $this->assertSame('A', $this->order->fresh()->cut);
    }

    public function test_the_stroke_file_alone_counts_as_a_change(): void
    {
        $this->actingAsUpdater('ProductionOrder');

        $this->post($this->updateUri('ProductionOrder', $this->order), [
            '_method' => 'PUT',
            'strokes_file' => ['file' => UploadedFile::fake()->create('ZTOP-A.pdf', 20, 'application/pdf'), 'photo_type_id' => 3, 'photo_subtype_id' => 15],
        ], ['Accept' => 'application/json'])->assertStatus(200);
    }

    public function test_empty_and_unchanged_bodies_are_rejected(): void
    {
        $this->actingAsUpdater('ProductionOrder');

        $this->edit([])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->edit(['efficiency' => 85, 'width' => 1.6, 'observation' => 'ZTEST', 'status' => ProductionOrder::PENDING, 'cut' => 'A', 'pocket_fabric' => false, 'color_id' => $this->colors[1]->id, 'fabric_id' => $this->fabric->id])
            ->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
        $this->edit(['settings' => [['large' => 3.41, 'quantity' => 20], ['large' => 4.66, 'quantity' => 8]]])->assertStatus(422)->assertJsonValidationErrors(['fields']);
    }

    public function test_full_body_as_the_screen_sends_it_and_audit(): void
    {
        $this->actingAsUpdater('ProductionOrder');
        $quantity = $this->order->production_order_details()->where('model_type', Supply::class)->first()->production_order_detail_quantities()->first();

        $this->edit([
            'technical_sheet_id' => $this->sheet->id,
            'efficiency' => 85,
            'cut' => 'A',
            'fabric_id' => $this->fabric->id,
            'color_id' => $this->colors[1]->id,
            'width' => 1.6,
            'pocket_fabric' => false,
            'observation' => 'ZTEST COMPLETO',
            'status' => ProductionOrder::PENDING,
            'production_place' => 'BLESS',
            'supplier_id' => null,
            'settings' => [['large' => 4.66, 'quantity' => 8], ['large' => 3.41, 'quantity' => 20]],
            'reasigned_curve' => false,
            'production_order_details' => [
                ['model_type' => Supply::class, 'model_id' => $this->fabric->id, 'destination' => null, 'rows' => [['id' => 1, 'sizes' => [['id' => $quantity->id, 'size_id' => $this->sizes[1]->id, 'quantity' => 10]]]]],
                ['model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'NACIONAL', 'sizes' => [['size_id' => $this->sizes[1]->id, 'quantity' => 12], ['size_id' => $this->sizes[2]->id, 'quantity' => 8]]],
            ],
        ])->assertOk();

        $this->assertSame('ZTEST COMPLETO', $this->order->fresh()->observation);

        $this->edit(['observation' => 'ZTEST AUDITADA'])->assertOk();
        $audit = $this->order->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertSame(['observation'], array_keys($audit->new_values));
    }

    private function piece(string $name): Piece
    {
        return $this->make('Piece', ['name' => $name, 'description' => 'ZTEST']);
    }

    private function pieceDetail(Piece $piece, int $quantity): ProductionOrderDetail
    {
        return $this->make('ProductionOrderDetail', ['production_order_id' => $this->order->id, 'model_type' => Piece::class, 'model_id' => $piece->id, 'settings' => ['quantity' => $quantity]]);
    }

    private function roll(string $name, int $meters = 100): Supply
    {
        return $this->make('Supply', ['name' => $name, 'description' => 'ZTEST', 'settings' => ['values' => ['meters' => $meters]]]);
    }

    private function rollDetail(Supply $roll, int $quantity): ProductionOrderDetail
    {
        return $this->make('ProductionOrderDetail', ['production_order_id' => $this->order->id, 'model_type' => Supply::class, 'model_id' => $roll->id, 'settings' => ['quantity' => $quantity]]);
    }

    private function curve(string $destination, int $first, int $second): array
    {
        return ['model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => $destination, 'sizes' => [['size_id' => $this->sizes[1]->id, 'quantity' => $first], ['size_id' => $this->sizes[2]->id, 'quantity' => $second]]];
    }

    private function fabricQuantities(): array
    {
        return app(ProductionOrderCurveService::class)->fabricDetails($this->order->id)->first()->production_order_detail_quantities()->orderBy('size_id')->pluck('quantity', 'size_id')->all();
    }

    public function test_a_single_destination_changes_without_touching_the_rest(): void
    {
        $this->actingAsUpdater('ProductionOrder');
        $before = $this->details($this->order);

        $this->edit(['production_order_details' => [$this->curve('MEDELLIN', 5, 6)]])->assertOk();

        $after = $this->details($this->order);
        $this->assertSame($before, array_slice($after, 0, count($before)));
        $this->assertCount(count($before) + 1, $after);
        $this->assertSame([Product::class, $this->product->id, 'MEDELLIN', $this->sizes[1]->id.':5,'.$this->sizes[2]->id.':6'], $after[count($after) - 1]);
    }

    public function test_omitting_an_element_does_not_remove_it_and_removed_details_does(): void
    {
        $this->actingAsUpdater('ProductionOrder');
        $piece = $this->piece('ZTEST PIEZA UNO');
        $other_piece = $this->piece('ZTEST PIEZA DOS');
        $roll = $this->roll('ZTEST ROLLO UNO');
        $this->pieceDetail($piece, 4);
        $this->pieceDetail($other_piece, 2);
        $this->rollDetail($roll, 30);

        $this->edit(['production_order_details' => [['model_type' => Piece::class, 'model_id' => $other_piece->id, 'destination' => null, 'settings' => ['quantity' => 3]]]])->assertOk();
        $this->assertSame(4, $this->order->production_order_details()->where('model_id', $piece->id)->first()->settings->quantity);
        $this->assertSame(3, $this->order->production_order_details()->where('model_id', $other_piece->id)->first()->settings->quantity);
        $this->assertTrue($this->order->production_order_details()->where('model_id', $roll->id)->exists());

        // NACIONAL es el único destino con unidades: quitarlo dejaría el lote en 0
        $this->edit(['removed_details' => [['model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'NACIONAL']]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['production_order_details.'.Product::class.'.NACIONAL.model_id' => 'El lote no puede quedar sin unidades: al menos un destino debe tener curva.']);
        $this->edit(['production_order_details' => [$this->curve('MEDELLIN', 5, 6)]])->assertOk();

        $this->edit(['removed_details' => [
            ['model_type' => Piece::class, 'model_id' => $piece->id],
            ['model_type' => Supply::class, 'model_id' => $roll->id],
            ['model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'NACIONAL'],
        ]])->assertOk();

        $this->assertFalse($this->order->production_order_details()->where('model_id', $piece->id)->exists());
        $this->assertFalse($this->order->production_order_details()->where('model_id', $roll->id)->exists());
        $this->assertTrue($this->order->production_order_details()->where('model_id', $other_piece->id)->exists());
        $curve = $this->order->production_order_details()->where('model_type', Product::class)->where('destination', 'NACIONAL')->first();
        $this->assertSame(0, (int) $curve->production_order_detail_quantities()->sum('quantity'));
        $this->assertSame([$this->sizes[1]->id => 10], $this->fabricQuantities());

        $this->edit(['removed_details' => [['model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'MEDELLIN']]])->assertStatus(422);
    }

    public function test_a_cancelled_lot_does_not_receive_reassigned_curve(): void
    {
        $this->actingAsUpdater('ProductionOrder');
        $origin = $this->order($this->sheet, 'Y', 'ZT7770001');
        $reassignment = ['reasigned_curve' => true, 'reassigned_origins' => [[
            'production_order_id' => $origin->id, 'selected_rows' => ['NACIONAL'], 'reassigned_details' => [['location' => 'NACIONAL', 'sizes' => []]],
        ]]];

        $this->assertNotContains('No se puede reasignar curva a un lote Cancelado.', $this->edit($reassignment)->json('errors.reassigned_origins') ?? []);
        $this->edit($reassignment + ['status' => ProductionOrder::CANCELLED])->assertStatus(422)->assertJsonValidationErrors(['reassigned_origins' => 'No se puede reasignar curva a un lote Cancelado.']);

        $this->order->status = ProductionOrder::CANCELLED;
        $this->order->save();

        $this->edit($reassignment)->assertStatus(422)->assertJsonValidationErrors(['reassigned_origins' => 'No se puede reasignar curva a un lote Cancelado.']);
    }

    public function test_what_cannot_be_removed_is_rejected(): void
    {
        $this->actingAsUpdater('ProductionOrder');
        $piece = $this->piece('ZTEST PIEZA TRES');
        $this->pieceDetail($piece, 4);

        $this->edit(['removed_details' => [['model_type' => Supply::class, 'model_id' => $this->fabric->id]]])->assertStatus(422)->assertJsonValidationErrors(['removed_details.0']);
        $this->edit(['removed_details' => [['model_type' => Piece::class, 'model_id' => 999999999]]])->assertStatus(422)->assertJsonValidationErrors(['removed_details.0']);
        $this->edit(['removed_details' => [['model_type' => Product::class, 'model_id' => $this->product->id]]])->assertStatus(422)->assertJsonValidationErrors(['removed_details.0']);
        $this->edit([
            'production_order_details' => [['model_type' => Piece::class, 'model_id' => $piece->id, 'destination' => null, 'settings' => ['quantity' => 9]]],
            'removed_details' => [['model_type' => Piece::class, 'model_id' => $piece->id]],
        ])->assertStatus(422)->assertJsonValidationErrors(['removed_details.0']);

        $this->assertTrue($this->order->production_order_details()->where('model_id', $piece->id)->exists());
    }

    public function test_pieces_and_rolls_need_a_quantity_above_zero(): void
    {
        $this->actingAsUpdater('ProductionOrder');
        $piece = $this->piece('ZTEST PIEZA CERO');
        $roll = $this->roll('ZTEST ROLLO CERO', 10);

        $this->edit(['production_order_details' => [['model_type' => Piece::class, 'model_id' => $piece->id, 'destination' => null, 'settings' => ['quantity' => 0]]]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(["pieces.{$piece->id}" => 'La cantidad de la pieza debe ser un valor numérico mayor que cero.']);
        $this->edit(['production_order_details' => [['model_type' => Supply::class, 'model_id' => $roll->id, 'destination' => null, 'settings' => ['quantity' => 0]]]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(["rolls.{$roll->id}" => 'La cantidad del rollo debe ser un valor numérico mayor que cero.']);
        $this->edit(['production_order_details' => [['model_type' => Supply::class, 'model_id' => $roll->id, 'destination' => null, 'settings' => ['quantity' => 11]]]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(["rolls.{$roll->id}"]);
        $this->edit(['production_order_details' => [['model_type' => Supply::class, 'model_id' => $roll->id, 'destination' => null, 'settings' => ['quantity' => 8]]]])->assertOk();

        $this->assertFalse($this->order->production_order_details()->where('model_id', $piece->id)->exists());
    }

    public function test_a_started_lot_rejects_changing_or_removing_curve_pieces_and_rolls(): void
    {
        $this->actingAsUpdater('ProductionOrder');
        $piece = $this->piece('ZTEST PIEZA EMPEZADA');
        $this->pieceDetail($piece, 4);
        $detail = $this->order->production_order_details()->where('model_type', Product::class)->first();
        $process = $this->make('Process', ['name' => 'ZTEST PROCESO EMPEZADO', 'description' => 'ZTEST', 'settings' => ['subprocesses' => false, 'in_technical_sheet' => true, 'in_production_order' => false, 'color' => null, 'any_workstation' => false, 'reprocesses' => false, 'holding' => false]]);
        $this->make('Movement', ['model_type' => Process::class, 'model_id' => $process->id, 'production_order_detail_id' => $detail->id]);

        $this->edit(['production_order_details' => [$this->curve('NACIONAL', 13, 8)]])->assertStatus(422);
        $this->edit(['removed_details' => [['model_type' => Piece::class, 'model_id' => $piece->id]]])->assertStatus(422)->assertJsonValidationErrors(['pieces']);
        $this->edit(['removed_details' => [['model_type' => Product::class, 'model_id' => $this->product->id, 'destination' => 'NACIONAL']]])->assertStatus(422);

        $this->edit(['production_order_details' => [['model_type' => Piece::class, 'model_id' => $piece->id, 'destination' => null, 'settings' => ['quantity' => 5]]]])->assertOk();
        $this->assertTrue($this->order->production_order_details()->where('model_id', $piece->id)->exists());
        $this->assertSame(12, (int) $detail->production_order_detail_quantities()->where('size_id', $this->sizes[1]->id)->value('quantity'));
    }

    public function test_the_fabric_cells_that_do_not_arrive_are_left_in_zero_and_it_cannot_be_all_zero(): void
    {
        $this->actingAsUpdater('ProductionOrder');
        $quantity = $this->order->production_order_details()->where('model_type', Supply::class)->first()->production_order_detail_quantities()->first();

        $this->edit(['production_order_details' => [['model_type' => Supply::class, 'model_id' => $this->fabric->id, 'destination' => null, 'rows' => [['id' => 1, 'sizes' => [['id' => null, 'size_id' => $this->sizes[2]->id, 'quantity' => 7]]]]]]])->assertOk();
        $this->assertSame([$this->sizes[1]->id => 0, $this->sizes[2]->id => 7], $this->fabricQuantities());

        $this->edit(['production_order_details' => [['model_type' => Supply::class, 'model_id' => $this->fabric->id, 'destination' => null, 'rows' => [['id' => 1, 'sizes' => [['id' => $quantity->id, 'size_id' => $this->sizes[1]->id, 'quantity' => 0]]]]]]])->assertStatus(422);
        $this->edit(['production_order_details' => [['model_type' => Supply::class, 'model_id' => $this->fabric->id, 'destination' => null, 'rows' => []]]])->assertStatus(422);
        $this->assertSame([$this->sizes[1]->id => 0, $this->sizes[2]->id => 7], $this->fabricQuantities());
    }

    public function test_details_equal_to_the_saved_ones_are_no_change_and_the_rest_of_the_body_still_applies(): void
    {
        $this->actingAsUpdater('ProductionOrder');
        $quantity = $this->order->production_order_details()->where('model_type', Supply::class)->first()->production_order_detail_quantities()->first();
        $same = [
            ['model_type' => Supply::class, 'model_id' => $this->fabric->id, 'destination' => null, 'rows' => [['id' => 1, 'sizes' => [['id' => $quantity->id, 'size_id' => $this->sizes[1]->id, 'quantity' => '10']]]]],
            $this->curve('NACIONAL', 8, 12),
        ];
        $same[1]['sizes'] = array_reverse($same[1]['sizes']);
        $same[1]['sizes'][0]['quantity'] = 8;
        $same[1]['sizes'][1]['quantity'] = 12;

        $this->edit(['production_order_details' => $same])->assertStatus(422)->assertJsonValidationErrors(['fields']);
        $this->edit(['production_order_details' => [$this->curve('NACIONAL', 12, 8)]])->assertStatus(422)->assertJsonValidationErrors(['fields']);
        $this->edit(['production_order_details' => [$this->curve('NACIONAL', 12, 8)], 'observation' => 'ZTEST CON IGUALES'])->assertOk();
        $this->assertSame('ZTEST CON IGUALES', $this->order->fresh()->observation);
    }

    public function test_changing_a_piece_a_removing_another_and_a_scalar_in_one_edit(): void
    {
        $this->actingAsUpdater('ProductionOrder');
        $kept = $this->piece('ZTEST PIEZA CAMBIA');
        $gone = $this->piece('ZTEST PIEZA QUITA');
        $this->pieceDetail($kept, 1);
        $this->pieceDetail($gone, 2);

        $this->edit([
            'efficiency' => 91,
            'production_order_details' => [['model_type' => Piece::class, 'model_id' => $kept->id, 'destination' => null, 'settings' => ['quantity' => 6]]],
            'removed_details' => [['model_type' => Piece::class, 'model_id' => $gone->id]],
        ])->assertOk();

        $this->assertSame(6, $this->order->production_order_details()->where('model_id', $kept->id)->first()->settings->quantity);
        $this->assertFalse($this->order->production_order_details()->where('model_id', $gone->id)->exists());
        $this->assertEquals(91, $this->order->fresh()->efficiency);
    }
}
