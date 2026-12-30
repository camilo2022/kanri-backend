<?php

namespace Tests\Feature\PartialUpdate;

use App\Http\Controllers\ProductivityDetailController;
use App\Models\Employee;
use App\Models\MovementDetail;
use App\Models\Process;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\Productivity;
use App\Models\ProductivityDetail;
use App\Models\Rule;
use App\Models\Stop;
use App\Models\Subprocess;
use App\Models\Supply;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;
use App\Models\Trademark;
use App\Services\ProductivityDetailService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Registro de trabajo programado: edición enviando solo lo que cambia. Lo que no llega se completa con lo guardado antes de
 * validar, así que un parcial y el cuerpo completo equivalente deben dejar el mismo estado (tiempos, reparto, empleados y regla).
 */
class ProductivityDetailTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private Process $process;

    private Productivity $shift;

    private ProductionOrder $order;

    private ProductionOrder $second_order;

    private Rule $rule;

    private Subprocess $units_station;

    private Subprocess $lot_station;

    private Subprocess $other_station;

    private Trademark $trademark;

    private bool $typed = false;

    /** @var array<int, Employee> */
    private array $employees = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        $this->process = $this->make('Process', ['name' => 'ZTEST PROCESO PROG', 'description' => 'ZTEST', 'settings' => [
            'subprocesses' => true, 'subprocess_flow' => 'sequence', 'in_technical_sheet' => true, 'in_production_order' => true, 'color' => null,
            'any_workstation' => false, 'reprocesses' => false, 'holding' => false,
        ]]);

        // El primer puesto se programa por unidades; el último del primer proceso crea el ingreso y se programa por lote
        $this->units_station = $this->subprocess('ZTEST PUESTO UNIDADES', true);
        $this->lot_station = $this->subprocess('ZTEST PUESTO LOTE');
        $this->other_station = $this->subprocess('ZTEST PUESTO UNIDADES DOS', true);
        $this->units_station->after_subprocesses()->sync([$this->lot_station->id]);
        $this->other_station->after_subprocesses()->sync([$this->lot_station->id]);

        foreach ([1, 2, 3] as $n) {
            $this->employees[$n] = $this->employee(['workstation_id' => $this->units_station->id]);
        }
        $this->employees[4] = $this->employee(['workstation_id' => $this->lot_station->id]);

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

        $trademark = $this->trademark = $this->make('Trademark', ['name' => 'ZTEST MARCA PROG', 'description' => 'ZTEST', 'settings' => ['code' => 'ZP']]);
        $trademark->sizes()->sync(array_map(fn ($size) => $size->id, $sizes));
        $product = $this->make('Product', ['code' => 'ZTPR'.random_int(100, 999), 'trademark_id' => $trademark->id, 'subcategory_id' => $this->catalog('Subcategory', 'ZTEST SUBCATEGORIA PROG')]);
        $sheet = $this->make('TechnicalSheet', [
            'product_id' => $product->id,
            'collection_id' => $this->catalog('Collection', 'ZTEST COLECCION PROG'),
            'garment_type_id' => $this->catalog('GarmentType', 'ZTEST TIPO PRENDA PROG'),
            'wash_tone_id' => $this->catalog('WashTone', 'ZTEST TONO PROG'),
            'boot_type_id' => $this->catalog('BootType', 'ZTEST BOTA PROG'),
        ]);
        $this->make('TechnicalSheetDetail', ['technical_sheet_id' => $sheet->id, 'model_type' => Process::class, 'model_id' => $this->process->id, 'status' => TechnicalSheetDetail::APPROVED]);

        $this->order = $this->productionOrder($sheet, $product, $sizes, 'A', 'ZT0000011');
        $this->second_order = $this->productionOrder($sheet, $product, $sizes, 'B', 'ZT0000012');

        $this->rule = $this->rule('ZTEST REGLA PROG UNO', []);
    }

    private function subprocess(string $name, bool $manual = false): Subprocess
    {
        $subprocess = $this->make('Subprocess', ['name' => $name, 'description' => 'ZTEST', 'settings' => ['operations' => false, 'in_technical_sheet' => false, 'in_production_order' => false, 'color' => null, 'productivity_measurement' => 'units', 'time_multiplier' => $manual ? 'manual' : null]]);
        $subprocess->process()->sync([$this->process->id]);

        return $subprocess;
    }

    private function rule(string $name, array $trademarks): Rule
    {
        $rule = $this->make('Rule', ['name' => $name, 'description' => null, 'settings' => ['capacities' => [['people' => 1, 'time' => 30, 'time_unit' => 'seg']]]]);
        $rule->related(Process::class)->sync([$this->process->id]);

        if ($trademarks) {
            $rule->related(Trademark::class)->sync($trademarks);
        }

        return $rule;
    }

    private function productionOrder(TechnicalSheet $sheet, Product $product, array $sizes, string $cut, string $consecutive): ProductionOrder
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
            'settings' => [['large' => '4.66', 'quantity' => '8']],
            'status' => ProductionOrder::APPROVED,
        ]);

        $curve = $this->make('ProductionOrderDetail', ['production_order_id' => $order->id, 'model_type' => Product::class, 'model_id' => $product->id, 'destination' => 'NACIONAL']);
        $this->make('ProductionOrderDetailQuantities', ['production_order_detail_id' => $curve->id, 'size_id' => $sizes[1]->id, 'quantity' => 60]);
        $this->make('ProductionOrderDetailQuantities', ['production_order_detail_id' => $curve->id, 'size_id' => $sizes[2]->id, 'quantity' => 40]);

        // El primer proceso recibe el lote completo (ingreso aprobado de la curva)
        $movement = $this->make('Movement', ['model_type' => Process::class, 'model_id' => $this->process->id, 'production_order_detail_id' => $curve->id]);
        $received = $this->make('MovementDetail', ['movement_id' => $movement->id, 'status' => MovementDetail::APPROVED]);
        $this->make('MovementDetailQuantity', ['movement_detail_id' => $received->id, 'size_id' => $sizes[1]->id, 'quantity' => 60]);
        $this->make('MovementDetailQuantity', ['movement_detail_id' => $received->id, 'size_id' => $sizes[2]->id, 'quantity' => 40]);

        // Sin rollos asignados el lote no se programa en el primer proceso
        $roll = Supply::create(['name' => 'ZTEST ROLLO '.$consecutive, 'description' => 'ZTEST ROLLO', 'settings' => ['values' => ['meters' => 100]]]);
        $this->make('ProductionOrderDetail', ['production_order_id' => $order->id, 'model_type' => Supply::class, 'model_id' => $roll->id, 'settings' => ['quantity' => 100]]);

        // El lote ya se trabajó otro día en un puesto del proceso: con el ingreso aprobado y sin registros en los puestos
        // contaría como que ya pasó por el proceso y no se dejaría programar (ProductivityDetailService::workedError)
        $earlier = new Productivity;
        $earlier->model_type = Process::class;
        $earlier->model_id = $this->process->id;
        $earlier->date = '2037-06-10';
        $earlier->start_time = '08:00';
        $earlier->end_time = '17:00';
        $earlier->settings = ['goal_hour' => 300];
        $earlier->save();
        $this->make('ProductivityDetail', [
            'productivity_id' => $earlier->id, 'model_type' => Subprocess::class, 'model_id' => $this->units_station->id, 'production_order_id' => $order->id,
            'rule_id' => $this->make('Rule', ['name' => 'ZTEST REGLA PREVIA '.$consecutive, 'description' => null, 'settings' => ['capacities' => [['people' => 1, 'time' => 30, 'time_unit' => 'seg']]]])->id, 'start' => '2037-06-10 08:00:00', 'end' => '2037-06-10 08:10:00', 'settings' => ['scanned_at' => '2037-06-10 08:00:00'],
        ]);

        return $order;
    }

    private function actAs(): void
    {
        $user = $this->makeUser(['productivity.store', 'productivity.productivity_details.store', 'productivity.update', 'productivity.productivity_details.update']);
        $user->processes()->sync([$this->process->id]);
        $this->actingAs($user, 'sanctum');
    }

    private function store(array $data)
    {
        $route = Route::getRoutes()->getByAction('App\\Http\\Controllers\\ProductivityDetailController@store');

        return $this->postJson('/'.$route->uri(), $data);
    }

    private function edit(ProductivityDetail $detail, array $data)
    {
        return $this->putJson('/'.preg_replace('/\{\w+\}/', (string) $detail->id, $this->updateRoute('ProductivityDetail')->uri()), $data);
    }

    private function body(array $override = []): array
    {
        return $override + [
            'productivity_id' => $this->shift->id,
            'model_type' => Subprocess::class,
            'model_id' => $this->units_station->id,
            'production_order_id' => $this->order->id,
            'start' => '08:00',
            'employees' => [$this->employees[1]->id, $this->employees[2]->id],
            'multiplier' => 2,
            'units' => $this->typed ? 30 : null,
            'end' => null,
        ];
    }

    private Productivity $twin_shift;

    private function twinShift(): Productivity
    {
        $shift = $this->shift->replicate();
        $shift->date = '2037-06-17';
        $shift->save();

        return $shift;
    }

    /**
     * Programa el registro y su hermano (otra fila del mismo lote) en el turno y devuelve el registro.
     */
    private function schedule(Productivity $shift, array $override = []): ProductivityDetail
    {
        $this->store($this->body(['productivity_id' => $shift->id, 'start' => '10:00', 'employees' => [$this->employees[3]->id]]))->assertSuccessful();
        // El puesto por lote va después de los dos puestos por unidades: se programa primero el otro
        if (($override['model_id'] ?? null) === $this->lot_station->id) {
            $this->store($this->body(['productivity_id' => $shift->id, 'model_id' => $this->other_station->id, 'start' => '08:00', 'employees' => [$this->employees[2]->id]]))->assertSuccessful();
        }

        $this->store($this->body($override + ['productivity_id' => $shift->id]))->assertSuccessful();

        return ProductivityDetail::where('productivity_id', $shift->id)->orderByDesc('id')->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(ProductivityDetail $detail): array
    {
        $detail = $detail->fresh();
        $day = $detail->productivity->date->format('Y-m-d');
        $clean = fn ($value) => json_decode(str_replace($day, 'D', (string) json_encode($value)), true);
        $row = fn (ProductivityDetail $item) => [
            'workstation' => [$item->model_type, $item->model_id],
            'order' => $item->production_order_id,
            'rule' => $item->rule_id,
            'start' => $item->start->format('H:i:s'),
            'end' => $item->end?->format('H:i:s'),
            'settings' => $clean($item->settings),
            'employees' => $item->models()->where('model_type', Employee::class)->orderBy('model_id')->get()->map(fn ($model) => [$model->model_id, $clean($model->settings)])->all(),
        ];

        return $row($detail) + ['siblings' => ProductivityDetail::where('productivity_id', $detail->productivity_id)->whereKeyNot($detail->id)->orderBy('id')->get()->map($row)->all()];
    }

    /**
     * Equivalencia: el mismo cambio hecho por partes en un turno y con el cuerpo completo en un turno gemelo deja el mismo estado.
     *
     * @param  array<string, mixed>  $start  Cómo se programa el registro (campos distintos de los de base)
     * @param  array<string, mixed>  $change  Lo que cambia la edición
     */
    private function assertEquivalent(array $start, array $change): void
    {
        $this->actAs();
        $this->twin_shift = $this->twinShift();

        $partial = $this->schedule($this->shift, $start);
        $full = $this->schedule($this->twin_shift, $start);

        $before = $this->snapshot($partial);
        $this->edit($partial, $change)->assertSuccessful();
        $this->assertNotEquals($before, $this->snapshot($partial), 'La edición no cambió nada');

        $body = array_merge($this->body($start), $change);
        unset($body['productivity_id']);
        $this->edit($full, $body)->assertSuccessful();

        $this->assertEquals($this->snapshot($full), $this->snapshot($partial));
    }

    public function test_editing_only_the_employees_reaches_the_same_state_as_the_full_body(): void
    {
        $this->assertEquivalent([], ['employees' => [$this->employees[1]->id, $this->employees[4]->id]]);
    }

    public function test_editing_only_the_start_reaches_the_same_state_as_the_full_body(): void
    {
        $this->assertEquivalent([], ['start' => '09:00']);
    }

    public function test_editing_only_the_reference_reaches_the_same_state_as_the_full_body(): void
    {
        $this->assertEquivalent([], ['production_order_id' => $this->second_order->id]);
    }

    public function test_editing_only_the_multiplier_reaches_the_same_state_as_the_full_body(): void
    {
        $this->assertEquivalent([], ['multiplier' => 5]);
    }

    public function test_changing_the_workstation_reaches_the_same_state_and_does_not_inherit_the_multiplier(): void
    {
        $this->assertEquivalent([], ['model_type' => Subprocess::class, 'model_id' => $this->other_station->id, 'multiplier' => 3]);

        $detail = ProductivityDetail::where('productivity_id', $this->shift->id)->orderByDesc('id')->first();
        $this->edit($detail, ['model_type' => Subprocess::class, 'model_id' => $this->units_station->id])->assertStatus(422)->assertJsonValidationErrors(['multiplier']);
        $this->assertSame($this->other_station->id, (int) $detail->fresh()->model_id);
        $this->assertEquals(3, $detail->fresh()->settings->multiplier);
    }

    private function lotStation(): array
    {
        return ['model_id' => $this->lot_station->id, 'employees' => [$this->employees[4]->id], 'start' => '13:00', 'end' => '14:00', 'multiplier' => null];
    }

    public function test_a_lot_station_edits_only_the_end(): void
    {
        $this->assertEquivalent($this->lotStation(), ['end' => '15:00']);
    }

    public function test_a_lot_station_edits_only_the_start(): void
    {
        $this->assertEquivalent($this->lotStation(), ['start' => '13:30']);
    }

    public function test_the_time_rule_is_only_recalculated_when_the_workstation_or_the_reference_change(): void
    {
        $this->actAs();
        $detail = $this->schedule($this->shift);
        $first_rule = $detail->rule_id;
        $better = $this->rule('ZTEST REGLA PROG DOS', [$this->trademark->id]);

        $this->edit($detail, ['employees' => [$this->employees[1]->id, $this->employees[2]->id, $this->employees[4]->id]])->assertSuccessful();
        $this->edit($detail, ['start' => '09:00'])->assertSuccessful();
        $this->edit($detail, ['multiplier' => 4])->assertSuccessful();
        $this->assertSame($first_rule, $detail->fresh()->rule_id);

        $this->edit($detail, ['production_order_id' => $this->second_order->id])->assertSuccessful();
        $this->assertSame($better->id, $detail->fresh()->rule_id);
        $this->assertNotSame($first_rule, $detail->fresh()->rule_id);
    }

    public function test_changing_the_employees_keeps_the_stops_untouched(): void
    {
        $this->actAs();
        $detail = $this->schedule($this->shift);
        $stop = $this->make('Stop', ['name' => 'ZTEST PARADA', 'description' => 'ZTEST', 'settings' => []]);
        $kept = $this->make('ProductivityDetailModel', ['productivity_detail_id' => $detail->id, 'model_type' => Stop::class, 'model_id' => $stop->id, 'settings' => ['start' => '09:00']]);
        $stops = fn () => $detail->models()->where('model_type', Stop::class)->orderBy('id')->get()->map(fn ($model) => [$model->id, $model->model_id, json_encode($model->settings)])->all();
        $before = $stops();

        $this->edit($detail, ['employees' => [$this->employees[1]->id, $this->employees[4]->id]])->assertSuccessful();

        $this->assertSame([$kept->id], array_column($stops(), 0));
        $this->assertSame($before, $stops());
        $this->assertEqualsCanonicalizing([$this->employees[1]->id, $this->employees[4]->id], $detail->models()->where('model_type', Employee::class)->pluck('model_id')->all());
    }

    public function test_the_employees_are_not_recreated_when_they_do_not_change(): void
    {
        $this->actAs();
        $detail = $this->schedule($this->shift);
        $ids = $detail->models()->where('model_type', Employee::class)->pluck('id')->sort()->values()->all();

        $this->edit($detail, ['start' => '09:00'])->assertSuccessful();
        $this->edit($detail, ['employees' => array_reverse($detail->models()->where('model_type', Employee::class)->pluck('model_id')->all()), 'start' => '09:30'])->assertSuccessful();

        $this->assertSame($ids, $detail->models()->where('model_type', Employee::class)->pluck('id')->sort()->values()->all());
    }

    public function test_empty_and_unchanged_bodies_are_rejected_and_the_context_keys_do_not_count(): void
    {
        $this->actAs();
        $detail = $this->schedule($this->shift);

        $this->edit($detail, [])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->edit($detail, ['pending_employees' => [$detail->id => [$this->employees[1]->id]], 'productivity_id' => $this->shift->id])->assertStatus(422)->assertJsonValidationErrors(['fields']);
        $this->edit($detail, ['start' => '08:00', 'multiplier' => '2', 'employees' => [$this->employees[2]->id, $this->employees[1]->id]])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
        $this->edit($detail, ['employees' => []])->assertStatus(422)->assertJsonValidationErrors(['employees']);
    }

    public function test_an_error_from_a_saved_value_says_which_field_it_is_about(): void
    {
        $this->actAs();
        $detail = $this->schedule($this->shift);
        TechnicalSheetDetail::query()->update(['status' => TechnicalSheetDetail::PENDING]);

        $response = $this->edit($detail, ['start' => '09:00'])->assertStatus(422);

        $this->assertStringContainsString('Referencia (ya guardado, no lo enviaste):', $response->json('errors.production_order_id.0'));
        $this->assertStringNotContainsString('ya guardado', (string) $this->edit($detail, ['production_order_id' => $this->order->id, 'start' => '09:00'])->json('errors.production_order_id.0'));
    }

    public function test_a_started_record_cannot_be_edited(): void
    {
        $this->actAs();
        $detail = $this->schedule($this->shift);

        $settings = (array) $detail->settings;
        $settings['scanned_at'] = '2037-06-16 08:05:00';
        $detail->settings = $settings;
        $detail->save();

        $this->edit($detail, ['start' => '09:00'])->assertStatus(422)->assertJsonValidationErrors(['id']);
    }

    public function test_a_station_with_typed_units_edits_only_the_units(): void
    {
        $this->units_station->settings = array_merge((array) $this->units_station->settings, ['schedule_units' => 'typed']);
        $this->units_station->save();
        $this->typed = true;

        $this->assertEquivalent([], ['units' => 40]);
    }

    private function standardOf(ProductivityDetail $detail): array
    {
        return json_decode(json_encode($detail->fresh()->settings->standard ?? null), true) ?? [];
    }

    private function setRuleTime(Rule $rule, int $time): void
    {
        $rule->settings = ['capacities' => [['people' => 1, 'time' => $time, 'time_unit' => 'seg']]];
        $rule->save();
    }

    public function test_scheduling_freezes_the_standard_of_the_rule(): void
    {
        $this->actAs();
        $detail = $this->schedule($this->shift);

        $this->assertEquals([
            'measurement' => 'units',
            'capacities' => [['people' => 1, 'time' => 30.0, 'time_unit' => 'seg']],
            'factor' => ['mode' => 'manual', 'value' => 2.0],
        ], $this->standardOf($detail));

        // Editar la regla después no cambia lo ya programado
        $this->setRuleTime($this->rule, 99);
        $this->assertEquals(30.0, $this->standardOf($detail)['capacities'][0]['time']);
    }

    public function test_the_standard_is_kept_when_only_the_hour_or_the_employees_change(): void
    {
        $this->actAs();
        $detail = $this->schedule($this->shift);
        $this->setRuleTime($this->rule, 99);

        $this->edit($detail, ['start' => '09:00'])->assertSuccessful();
        $this->edit($detail, ['employees' => [$this->employees[1]->id, $this->employees[4]->id]])->assertSuccessful();

        $this->assertEquals(30.0, $this->standardOf($detail)['capacities'][0]['time']);
    }

    public function test_the_standard_is_rewritten_when_the_reference_or_the_workstation_change(): void
    {
        $this->actAs();
        $detail = $this->schedule($this->shift);
        $better = $this->rule('ZTEST REGLA PROG DOS', [$this->trademark->id]);
        $this->setRuleTime($better, 45);

        $this->edit($detail, ['production_order_id' => $this->second_order->id])->assertSuccessful();

        $this->assertEquals($better->id, $detail->fresh()->rule_id);
        $this->assertEquals(45.0, $this->standardOf($detail)['capacities'][0]['time']);
    }

    public function test_editing_the_multiplier_only_moves_the_factor_of_a_manual_station(): void
    {
        $this->actAs();
        $detail = $this->schedule($this->shift);
        $this->assertEquals(['mode' => 'manual', 'value' => 2.0], $this->standardOf($detail)['factor']);
        $this->setRuleTime($this->rule, 99);

        $this->edit($detail, ['multiplier' => 5])->assertSuccessful();

        $this->assertEquals(['mode' => 'manual', 'value' => 5.0], $this->standardOf($detail)['factor']);
        $this->assertEquals(30.0, $this->standardOf($detail)['capacities'][0]['time']);
    }

    public function test_changing_the_buttons_of_the_sheet_does_not_change_the_factor_already_frozen(): void
    {
        $this->actAs();
        $sheet = $this->order->technical_sheet;
        $sheet->number_of_buttons = 4;
        $sheet->save();
        $this->units_station->settings = array_merge((array) $this->units_station->settings, ['time_multiplier' => 'buttons']);
        $this->units_station->save();

        $detail = $this->schedule($this->shift);
        $this->assertEquals(['mode' => 'buttons', 'value' => 4.0], $this->standardOf($detail)['factor']);

        $sheet->number_of_buttons = 6;
        $sheet->save();
        $this->edit($detail, ['start' => '09:00'])->assertSuccessful();

        $this->assertEquals(['mode' => 'buttons', 'value' => 4.0], $this->standardOf($detail)['factor']);
    }

    public function test_starting_rewrites_the_standard_with_the_rule_of_the_start(): void
    {
        $this->actAs();
        $detail = $this->schedule($this->shift);
        $this->setRuleTime($this->rule, 77);

        $controller = app(ProductivityDetailController::class);
        $method = new \ReflectionMethod($controller, 'startRow');
        $method->invoke(
            $controller,
            app(ProductivityDetailService::class),
            $this->shift,
            $this->process,
            $this->units_station,
            $this->order,
            $detail,
            collect([$this->employees[1]->id]),
            collect()
        );

        $this->assertEquals(77.0, $this->standardOf($detail)['capacities'][0]['time']);
        $this->assertNotNull($detail->fresh()->settings->scanned_at);
        $this->assertEquals('units', $this->standardOf($detail)['measurement']);
    }
}
