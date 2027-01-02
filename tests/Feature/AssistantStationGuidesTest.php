<?php

namespace Tests\Feature;

use App\Assistant\Tools\Query\QueryData;
use App\Mcp\McpFailure;
use App\Mcp\Support\SqlGate;
use App\Mcp\Support\SqlRunner;
use App\Models\MovementDetail;
use App\Models\Process;
use App\Models\Productivity;
use App\Models\ProductivityDetail;
use App\Models\ProductivityDetailModel;
use App\Models\Size;
use App\Models\Stop;
use App\Models\Subprocess;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use Mockery\MockInterface;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Los puestos de un turno pueden ser un subproceso, una operación o el proceso mismo (en CORTE los trabajos se guardan con el proceso como
 * puesto). Las guías de turnos, productividad y programación unen el puesto por su id, sin mirar el tipo, y le sirven a un líder de Corte y a
 * uno de Confección con sus permisos reales (sin mocks): ven lo mismo que la pantalla y nada del otro proceso.
 */
class AssistantStationGuidesTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    private const DAY = '2037-06-16';

    private Process $confection;

    private Subprocess $module;

    private Productivity $confection_shift;

    private ProductivityDetail $cut_work;

    private ProductivityDetail $confection_work;

    private User $cut_leader;

    private User $confection_leader;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->makeLot();

        $this->confection = $this->make('Process', ['name' => 'ZTEST CONFECCION', 'description' => 'ZTEST', 'settings' => [
            'subprocesses' => true, 'subprocess_flow' => 'sequence', 'in_technical_sheet' => true, 'in_production_order' => true, 'color' => null,
            'any_workstation' => false, 'reprocesses' => false, 'holding' => false,
        ]]);
        $this->module = $this->make('Subprocess', ['name' => 'ZTEST MODULO 3', 'description' => 'ZTEST', 'settings' => [
            'operations' => false, 'in_technical_sheet' => false, 'in_production_order' => false, 'color' => null, 'productivity_measurement' => 'units', 'time_multiplier' => null,
        ]]);
        $this->module->process()->sync([$this->confection->id]);

        $this->confection_shift = new Productivity;
        $this->confection_shift->model_type = Process::class;
        $this->confection_shift->model_id = $this->confection->id;
        $this->confection_shift->date = self::DAY;
        $this->confection_shift->start_time = '08:00';
        $this->confection_shift->end_time = '17:00';
        $this->confection_shift->settings = ['goal_hour' => 100];
        $this->confection_shift->save();

        // CORTE: el puesto es el proceso mismo, con unidades producidas
        $this->cut_work = $this->makeWork(['scheduled' => ['start' => self::DAY.' 08:00:00', 'end' => self::DAY.' 10:00:00', 'minutes' => 120, 'units' => 100]]);
        $this->cut_work->model_type = Process::class;
        $this->cut_work->model_id = $this->process->id;
        $this->cut_work->save();
        $this->makeProduced($this->cut_work, $this->received, 40);
        $this->link($this->cut_work);

        // CONFECCION: el puesto es un subproceso
        $this->confection_work = $this->make('ProductivityDetail', [
            'productivity_id' => $this->confection_shift->id,
            'model_type' => Subprocess::class,
            'model_id' => $this->module->id,
            'production_order_id' => $this->order->id,
            'rule_id' => $this->rule->id,
            'start' => self::DAY.' 09:00:00',
            'settings' => ['scanned_at' => self::DAY.' 09:01:00', 'scheduled' => ['start' => self::DAY.' 09:00:00', 'end' => self::DAY.' 11:00:00', 'minutes' => 120, 'units' => 60]],
        ]);
        $this->link($this->confection_work);

        $this->cut_leader = $this->leader($this->process);
        $this->confection_leader = $this->leader($this->confection);
    }

    private function link(ProductivityDetail $work): void
    {
        $employee = $this->employee();
        $link = new ProductivityDetailModel;
        $link->productivity_detail_id = $work->id;
        $link->model_type = $employee::class;
        $link->model_id = $employee->id;
        $link->settings = [];
        $link->save();
    }

    /**
     * Un líder con los permisos reales de quien trabaja productividad (los de Darly), sin mocks, y solo su proceso asignado.
     */
    private function leader(Process $process): User
    {
        $user = $this->makeUser([
            'productivity.all', 'productivity.find', 'productivity.productivity_details.all', 'productivity.store', 'productivity.productivity_details.store', 'productivity.update', 'productivity.productivity_details.update', 'productivity.delete', 'productivity.productivity_details.delete', 'productivity.workstation',
            'movements.all', 'movements.find', 'movements.save', 'technical_sheets.production_orders.all', 'technical_sheets.production_orders.find',
            'employees.all', 'people.all', 'assistant.chat',
        ]);
        $user->processes()->sync([$process->id]);

        return $user->fresh();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function query(User $user, string $sql, array $values): array
    {
        $sql = str_replace(array_keys($values), array_values($values), $sql);
        $prepared = app(SqlGate::class)->prepare($user, $sql);

        return Productivity::fromQuery($prepared['sql'])->map(fn ($row) => $row->getAttributes())->all();
    }

    private function named(string $guide, string $name): string
    {
        preg_match_all('/^### (\w+)[^\n]*\n.*?```sql\n(.*?)```/ms', file_get_contents(resource_path("assistant/guias/{$guide}.md")), $matches, PREG_SET_ORDER);

        return collect($matches)->mapWithKeys(fn (array $match) => [$match[1] => $match[2]])[$name];
    }

    private function block(string $guide, int $index): string
    {
        preg_match_all('/```sql\n(.*?)```/s', file_get_contents(resource_path("assistant/guias/{$guide}.md")), $blocks);

        return $blocks[1][$index];
    }

    private function values(Process $process, int $station_id): array
    {
        return [
            '[NOMBRE_PROCESO]' => $process->name,
            '[PROCESO_ID]' => (string) $process->id,
            '[PUESTO_ID]' => (string) $station_id,
            '[FECHA]' => self::DAY,
            '[DESDE]' => self::DAY,
            '[HASTA]' => self::DAY,
            '[REFERENCIA]' => 'ZZZ',
            '[CORTE]' => 'A',
        ];
    }

    private function screen(User $user, Productivity $shift): array
    {
        return collect($this->actingAs($user, 'sanctum')->getJson('/api/productivity/details/all/'.$shift->id)->assertSuccessful()->json('data.productivity_details'))->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function test_the_works_of_a_cut_shift_show_with_the_process_as_station_and_their_reference(): void
    {
        $rows = $this->query($this->cut_leader, $this->named('turnos', 'trabajos_turno'), $this->values($this->process, $this->process->id));

        $this->assertCount(1, $rows);
        $this->assertSame($this->process->name, $rows[0]['Puesto'], 'un puesto de tipo proceso muestra el nombre del proceso');
        $this->assertStringEndsWith('-A', $rows[0]['Referencia']);
        $this->assertSame('08:00', $rows[0]['Inicio']);
        $this->assertSame('En curso', $rows[0]['Estado']);
        $this->assertEquals(100, $rows[0]['Unidades programadas']);
        $this->assertNotEmpty($rows[0]['Personas']);
        $this->assertCount(count($this->screen($this->cut_leader, $this->shift)), $rows, 'lo mismo que la pantalla');

        $progress = $this->query($this->cut_leader, $this->named('turnos', 'avance_puestos_turno'), $this->values($this->process, $this->process->id));

        $this->assertCount(1, $progress);
        $this->assertSame($this->process->name, $progress[0]['Puesto']);
        $this->assertEquals(1, $progress[0]['Trabajos']);
        $this->assertEquals(40, $progress[0]['Producido']);
        $this->assertEquals(100, $progress[0]['Unidades programadas']);
    }

    public function test_the_works_of_a_confection_shift_show_with_the_module_as_station(): void
    {
        $rows = $this->query($this->confection_leader, $this->named('turnos', 'trabajos_turno'), $this->values($this->confection, $this->module->id));

        $this->assertCount(1, $rows);
        $this->assertSame($this->module->name, $rows[0]['Puesto']);
        $this->assertStringEndsWith('-A', $rows[0]['Referencia']);
        $this->assertSame('09:00', $rows[0]['Inicio']);
        $this->assertCount(count($this->screen($this->confection_leader, $this->confection_shift)), $rows, 'lo mismo que la pantalla');
    }

    public function test_each_leader_sees_only_the_works_of_his_process(): void
    {
        $other = $this->query($this->cut_leader, $this->named('turnos', 'trabajos_turno'), $this->values($this->confection, $this->module->id));

        $this->assertSame([], $other, 'el líder de Corte no ve los trabajos de Confección');

        $turnos = $this->query($this->confection_leader, $this->named('turnos', 'turnos_proceso'), $this->values($this->process, $this->process->id));
        $this->assertSame([], $turnos);
    }

    public function test_a_work_whose_station_is_a_process_appears_in_the_productivity_queries_by_station(): void
    {
        $values = $this->values($this->process, $this->process->id);

        $by_station = $this->query($this->cut_leader, $this->block('productividad', 0), $values);
        $this->assertCount(1, $by_station, 'producido por un puesto');
        $this->assertSame($this->process->name, $by_station[0]['Puesto']);
        $this->assertEquals(40, $by_station[0]['Producido']);

        $by_process = $this->query($this->cut_leader, $this->block('productividad', 1), $values);
        $this->assertCount(1, $by_process, 'producido en un proceso, por puesto');
        $this->assertSame($this->process->name, $by_process[0]['Puesto']);
        $this->assertEquals(40, $by_process[0]['Producido']);

        $who = $this->query($this->cut_leader, $this->block('productividad', 2), $values);
        $this->assertCount(1, $who, 'quién trabajó en un puesto');

        $confection = $this->query($this->confection_leader, $this->block('productividad', 0), $this->values($this->confection, $this->module->id));
        $this->assertCount(1, $confection, 'un trabajo sin unidades producidas sale con 0, no desaparece');
        $this->assertEquals(0, $confection[0]['Producido']);
    }

    public function test_a_scheduled_work_whose_station_is_a_process_appears_in_the_programming_by_station(): void
    {
        foreach (['lotes_puesto_fecha', 'lotes_puesto_rango'] as $name) {
            $rows = $this->query($this->cut_leader, $this->named('programacion', $name), $this->values($this->process, $this->process->id));

            $this->assertCount(1, $rows, $name);
            $this->assertStringEndsWith('-A', $rows[0]['Referencia'], $name);
        }

        $module = $this->query($this->confection_leader, $this->named('programacion', 'lotes_puesto_fecha'), $this->values($this->confection, $this->module->id));
        $this->assertCount(1, $module, 'un puesto de tipo subproceso sigue funcionando');

        $this->assertSame([], $this->query($this->cut_leader, $this->named('programacion', 'lotes_puesto_fecha'), $this->values($this->confection, $this->module->id)), 'sin ver el otro proceso');
    }

    /**
     * Un trabajo de CORTE (el puesto es el proceso) que ya terminó.
     */
    private function cutWork(string $start): ProductivityDetail
    {
        $work = $this->makeWork();
        $work->model_type = Process::class;
        $work->model_id = $this->process->id;
        $work->start = self::DAY.' '.$start.':00';
        $work->end = self::DAY.' '.$start.':59';
        $work->save();

        return $work;
    }

    /**
     * El ingreso que el trabajo crea al finalizar en el primer proceso: unidades CON talla, con el trabajo como origen.
     *
     * @param  array<int, int>  $quantities
     */
    private function ingress(ProductivityDetail $work, array $quantities): void
    {
        $detail = $this->make('MovementDetail', ['movement_id' => $this->movement->id, 'model_type' => ProductivityDetail::class, 'model_id' => $work->id, 'status' => MovementDetail::APPROVED]);

        foreach ($quantities as $quantity) {
            $size = $this->make('Size', ['name' => 'ZTEST TALLA '.Str::random(6), 'description' => 'ZTEST', 'settings' => ['finished_product' => true]]);
            $this->make('MovementDetailQuantity', ['movement_detail_id' => $detail->id, 'size_id' => $size->id, 'quantity' => $quantity]);
        }
    }

    /**
     * Lo que la pantalla suma por trabajo: el mapa `produced` (el +1) o, si no lo trae, las cantidades de los ingresos del trabajo.
     */
    private function screenProduced(User $user, Productivity $shift): array
    {
        $rows = $this->actingAs($user, 'sanctum')->getJson('/api/productivity/details/all/'.$shift->id)->assertSuccessful()->json('data.productivity_details');

        return collect($rows)->mapWithKeys(fn (array $row) => [$row['id'] => $row['produced'] !== null
            ? array_sum($row['produced'])
            : collect($row['movement_details'])->sum(fn (array $detail) => collect($detail['movement_detail_quantities'])->sum('quantity'))])->all();
    }

    public function test_the_cut_produced_is_the_ingress_of_the_work_and_is_never_counted_twice(): void
    {
        $with_ingress = $this->cutWork('10:00');
        $this->ingress($with_ingress, [60, 40]);
        $both = $this->cutWork('12:00');
        $this->makeProduced($both, $this->received, 30);
        $this->ingress($both, [10]);

        $values = $this->values($this->process, $this->process->id);
        $rows = collect($this->query($this->cut_leader, $this->block('productividad', 0), $values))->pluck('Producido')->map(fn ($units) => (int) $units)->sort()->values()->all();

        $this->assertSame([30, 40, 100], $rows, 'el +1 (40), el ingreso con tallas (100) y, con las dos formas, solo el contador (30)');

        $by_process = $this->query($this->cut_leader, $this->block('productividad', 1), $values);
        $this->assertEquals(170, $by_process[0]['Producido']);

        $progress = $this->query($this->cut_leader, $this->named('turnos', 'avance_puestos_turno'), $values);
        $this->assertSame($this->process->name, $progress[0]['Puesto']);
        $this->assertEquals(3, $progress[0]['Trabajos']);
        $this->assertEquals(170, $progress[0]['Producido']);

        $by_reference = $this->query($this->cut_leader, $this->block('productividad', 4), $values + ['ZZZ' => $this->order->technical_sheet->product->code]);
        $this->assertEquals(170, $by_reference[0]['Producido']);
    }

    public function test_the_units_of_a_shift_are_the_same_as_the_screen(): void
    {
        $with_ingress = $this->cutWork('10:00');
        $this->ingress($with_ingress, [60, 40]);

        $screen = $this->screenProduced($this->cut_leader, $this->shift);
        $this->assertEquals(40, $screen[$this->cut_work->id], 'la pantalla suma el +1');
        $this->assertEquals(100, $screen[$with_ingress->id], 'y el ingreso con tallas cuando no hay +1');

        $progress = $this->query($this->cut_leader, $this->named('turnos', 'avance_puestos_turno'), $this->values($this->process, $this->process->id));

        $this->assertEquals(array_sum($screen), $progress[0]['Producido'], 'el avance del turno da lo mismo que la pantalla');
    }

    public function test_a_closed_catalog_is_never_an_empty_answer(): void
    {
        $without = $this->makeUser(['productivity.all', 'productivity.find', 'productivity.productivity_details.all']);
        $without->processes()->sync([$this->process->id]);

        $rows = $this->query($without->fresh(), $this->named('turnos', 'turnos_proceso'), $this->values($this->process, $this->process->id));
        $this->assertCount(1, $rows, 'con productividad ve los nombres de los procesos');

        $nothing = $this->makeUser(['movements.all']);
        $nothing->processes()->sync([$this->process->id]);

        $this->expectException(McpFailure::class);
        $this->query($nothing->fresh(), "SELECT p.name FROM subitems p JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'", []);
    }

    /**
     * @return array<int, Size>
     */
    private function sizes(int $count): array
    {
        return array_map(fn () => $this->make('Size', ['name' => 'ZTEST CURVA '.Str::random(6), 'description' => 'ZTEST', 'settings' => ['finished_product' => true]]), range(1, $count));
    }

    /**
     * @param  array<int, int>  $quantities  talla → unidades
     */
    private function ingressBySize(ProductivityDetail $work, array $quantities): void
    {
        $detail = $this->make('MovementDetail', ['movement_id' => $this->movement->id, 'model_type' => ProductivityDetail::class, 'model_id' => $work->id, 'status' => MovementDetail::APPROVED]);

        foreach ($quantities as $size_id => $quantity) {
            $this->make('MovementDetailQuantity', ['movement_detail_id' => $detail->id, 'size_id' => $size_id, 'quantity' => $quantity]);
        }
    }

    /**
     * Un líder que ve productividad pero no el catálogo de tallas (sin productivity.find).
     */
    private function leaderWithoutSizes(Process $process): User
    {
        $user = $this->makeUser(['productivity.all', 'movements.all', 'movements.find', 'technical_sheets.production_orders.all', 'technical_sheets.production_orders.find']);
        $user->processes()->sync([$process->id]);

        return $user->fresh();
    }

    public function test_the_worked_curve_of_a_lot_and_of_a_shift_adds_the_ingress_of_every_work(): void
    {
        [$s1, $s2] = $this->sizes(2);
        $first = $this->cutWork('10:00');
        $this->ingressBySize($first, [$s1->id => 38, $s2->id => 20]);
        $second = $this->cutWork('12:00');
        $this->ingressBySize($second, [$s1->id => 38]);

        $values = $this->values($this->process, $this->process->id) + ['ZZZ' => $this->order->technical_sheet->product->code];

        foreach ([5, 6] as $index) {
            $rows = collect($this->query($this->cut_leader, $this->block('productividad', $index), $values))->mapWithKeys(fn (array $row) => [$row['Talla'] => (int) $row['Producido']])->all();

            $this->assertSame([$s1->name => 76, $s2->name => 20], $rows, 'cada talla suma los ingresos de todos los trabajos, no solo de uno');
        }
    }

    public function test_a_process_that_counts_by_unit_has_no_worked_curve(): void
    {
        $values = $this->values($this->process, $this->process->id);

        $rows = $this->query($this->cut_leader, $this->block('productividad', 6), $values);

        $this->assertSame([], $rows, 'el trabajo solo tiene el +1 (40), sin talla: no hay curva trabajada');

        $produced = $this->query($this->cut_leader, $this->block('productividad', 0), $values);
        $this->assertEquals(40, $produced[0]['Producido'], 'pero el total producido sí se da');
    }

    public function test_the_sizes_catalog_is_open_to_productivity(): void
    {
        $this->assertContains('productivity.productivity_details.all', config('assistant_tables.catalogs.16.permissions'));

        [$size] = $this->sizes(1);
        $work = $this->cutWork('10:00');
        $this->ingressBySize($work, [$size->id => 38]);
        $values = $this->values($this->process, $this->process->id) + ['ZZZ' => $this->order->technical_sheet->product->code];

        $rows = $this->query($this->cut_leader, $this->block('productividad', 6), $values);

        $this->assertSame($size->name, $rows[0]['Talla'], 'con productivity.find el líder ve el nombre de la talla');
    }

    public function test_an_improvised_query_that_joins_a_closed_catalog_by_id_says_so_instead_of_an_empty_answer(): void
    {
        [$size] = $this->sizes(1);
        $work = $this->cutWork('10:00');
        $this->ingressBySize($work, [$size->id => 38]);

        $sql = 'SELECT sz.name FROM movement_detail_quantities qi JOIN subitems sz ON sz.id = qi.size_id WHERE qi.size_id = '.$size->id;
        $closed = $this->leaderWithoutSizes($this->process);

        $this->assertSame([], $this->query($closed, $sql, []), 'el catálogo cerrado borra la fila sin avisar');
        $this->assertCount(1, $this->query($this->cut_leader, $sql, []), 'con el catálogo abierto la fila está');

        $this->mock(SqlRunner::class, fn (MockInterface $mock) => $mock->shouldReceive('run')->once()->andReturn(
            ['ok' => true, 'row_count' => 0, 'truncated' => false, 'rows' => [], 'catalogs_visible' => app(SqlGate::class)->prepare($closed, $sql)['catalogs']]
        ));

        $answer = json_decode((string) (new QueryData($closed, 'prueba-'.uniqid()))->handle(new Request(['sql' => $sql, 'only_for_me' => true])), true);

        $this->assertContains('Tallas', $answer['closed_catalogs']);
        $this->assertStringContainsString('nunca respondas «no hay»', $answer['message']);
    }

    /**
     * Un trabajo de CORTE entre dos horas del día de la prueba, en un turno con el descanso 08:00–08:15.
     */
    private function timedWork(string $start, string $end, array $stops = []): ProductivityDetail
    {
        $work = $this->cutWork('06:00');
        $work->start = self::DAY.' '.$start.':00';
        $work->end = self::DAY.' '.$end.':00';
        $work->save();

        foreach ($stops as [$from, $to, $name]) {
            $stop = new ProductivityDetailModel;
            $stop->productivity_detail_id = $work->id;
            $stop->model_type = Stop::class;
            $stop->model_id = $this->make('Stop', ['name' => $name, 'description' => $name, 'settings' => []])->id;
            $stop->settings = ['start' => self::DAY.' '.$from.':00', 'end' => $to ? self::DAY.' '.$to.':00' : null, 'automatic' => false];
            $stop->save();
        }

        return $work;
    }

    private function withBreak(): void
    {
        $this->shift->settings = array_merge((array) $this->shift->settings, ['break' => ['start' => '08:00', 'end' => '08:15']]);
        $this->shift->save();
    }

    /**
     * La consulta de paradas por trabajo, indexada por la hora de inicio del trabajo.
     *
     * @return array<string, array<string, mixed>>
     */
    private function stopsByStart(User $user, Process $process, int $station_id): array
    {
        $values = $this->values($process, $station_id) + ['ZZZ' => $this->order->technical_sheet->product->code];

        return collect($this->query($user, $this->block('productividad', 8), $values))->keyBy('Inicio')->all();
    }

    public function test_the_break_of_the_shift_is_a_stop_clipped_to_the_hours_of_the_work(): void
    {
        $this->withBreak();
        $this->timedWork('07:30', '08:20');
        $this->timedWork('08:10', '09:00');
        $this->timedWork('09:00', '10:00');
        $this->timedWork('07:00', '07:50');

        $rows = $this->stopsByStart($this->cut_leader, $this->process, $this->process->id);

        $this->assertEquals(15, $rows['07:30']['Descanso del turno (min)'], 'cruce completo: el descanso entero');
        $this->assertEquals(0, $rows['07:30']['Paradas registradas (min)']);
        $this->assertEquals(15, $rows['07:30']['Total detenido (min)']);
        $this->assertEquals(5, $rows['08:10']['Descanso del turno (min)'], 'cruce parcial: solo de 08:10 a 08:15');
        $this->assertEquals(0, $rows['09:00']['Descanso del turno (min)'], 'sin cruce: nada');
        $this->assertEquals(0, $rows['07:00']['Total detenido (min)']);
        $this->assertSame('terminado', $rows['07:30']['Trabajo']);
    }

    public function test_a_shift_without_a_break_has_no_rest_minutes(): void
    {
        $this->timedWork('07:30', '08:20', [['08:30', '08:40', 'BAÑO']]);

        $rows = $this->stopsByStart($this->cut_leader, $this->process, $this->process->id);

        $this->assertEquals(0, $rows['07:30']['Descanso del turno (min)']);
        $this->assertEquals(0, $rows['07:30']['Paradas registradas (min)'], 'la parada cae fuera del horario del trabajo y se recorta a nada');

        $inside = $this->timedWork('07:31', '09:00', [['08:30', '08:40', 'BAÑO']]);
        $rows = $this->stopsByStart($this->cut_leader, $this->process, $this->process->id);

        $this->assertEquals(10, $rows['07:31']['Paradas registradas (min)']);
        $this->assertEquals(10, $rows['07:31']['Total detenido (min)']);
        $this->assertNotNull($inside);
    }

    public function test_a_stop_inside_the_break_is_not_counted_twice(): void
    {
        $this->withBreak();
        $this->timedWork('07:30', '08:20', [['08:05', '08:10', 'BAÑO'], ['08:15', '08:30', 'LLAMADA']]);

        $row = $this->stopsByStart($this->cut_leader, $this->process, $this->process->id)['07:30'];

        $this->assertEquals(10, $row['Paradas registradas (min)'], '5 de la primera y 5 de la segunda, recortada al fin del trabajo (08:20)');
        $this->assertEquals(15, $row['Descanso del turno (min)']);
        $this->assertEquals(20, $row['Total detenido (min)'], 'la parada dentro del descanso no suma otra vez: 15 del descanso + 5 de 08:15 a 08:20');
    }

    public function test_overlapping_stops_are_joined_like_the_screen(): void
    {
        $this->timedWork('06:00', '09:30', [['08:30', '08:45', 'DESAYUNO'], ['08:40', '08:45', 'PAUSAS ACTIVAS']]);

        $row = $this->stopsByStart($this->cut_leader, $this->process, $this->process->id)['06:00'];

        $this->assertEquals(20, $row['Paradas registradas (min)'], 'cada parada con sus minutos');
        $this->assertEquals(15, $row['Total detenido (min)'], 'el tiempo que coincide se cuenta una vez');
    }

    public function test_a_work_in_progress_says_so_and_has_no_stop_minutes(): void
    {
        $rows = $this->stopsByStart($this->confection_leader, $this->confection, $this->module->id);

        $this->assertSame('en curso', $rows['09:00']['Trabajo']);
        $this->assertNull($rows['09:00']['Total detenido (min)']);
        $this->assertNull($rows['09:00']['Descanso del turno (min)']);
    }

    public function test_the_stop_detail_lists_the_registered_stops_and_the_break_apart(): void
    {
        $this->withBreak();
        $this->timedWork('07:30', '08:20', [['08:05', '08:10', 'BAÑO']]);
        $values = $this->values($this->process, $this->process->id) + ['ZZZ' => $this->order->technical_sheet->product->code];

        $rows = $this->query($this->cut_leader, $this->block('productividad', 9), $values);

        $this->assertSame(['Descanso del turno', 'Parada registrada'], collect($rows)->pluck('Tipo')->sort()->values()->all());
        $this->assertSame('BAÑO', collect($rows)->firstWhere('Tipo', 'Parada registrada')['Nombre'], 'el nombre sale de la parada del catálogo, no de settings');
        $break = collect($rows)->firstWhere('Tipo', 'Descanso del turno');
        $this->assertSame('DESCANSO DEL TURNO', $break['Nombre']);
        $this->assertSame('08:00', $break['Desde']);
        $this->assertEquals(15, $break['Minutos']);
        $this->assertEquals(5, collect($rows)->firstWhere('Tipo', 'Parada registrada')['Minutos']);
    }

    public function test_who_worked_a_lot_and_when_comes_with_the_people(): void
    {
        $work = $this->timedWork('07:30', '08:20');
        $this->link($work);

        $values = $this->values($this->process, $this->process->id) + ['ZZZ' => $this->order->technical_sheet->product->code];
        $row = collect($this->query($this->cut_leader, $this->block('productividad', 7), $values))->firstWhere('Inicio', '07:30');

        $this->assertSame('08:20', $row['Fin']);
        $this->assertSame($this->process->name, $row['Puesto']);
        $this->assertNotEmpty($row['Personas']);
    }

    public function test_the_lot_guide_asks_for_everything_only_when_they_ask_for_what_was_worked_and_never_says_it_found_nothing_it_did_not_look_for(): void
    {
        $guide = file_get_contents(resource_path('assistant/guias/productividad.md'));

        $this->assertStringContainsString('## Respuesta completa de un lote', $guide);
        $this->assertStringContainsString('No lo hagas para cualquier otra pregunta', $guide);
        $this->assertStringContainsString('Nunca digas «no encontré»', $guide);
        $this->assertStringContainsString('Kanri la calcula en la pantalla de productividad; yo no la calculo para este tipo de trabajo', $guide);
        $this->assertStringNotContainsString('Kanri no calcula eficiencia', $guide);

        $this->assertStringContainsString('«No encontré», «Kanri no tiene» y «Kanri no registra» solo se dicen de lo que SÍ consultaste', file_get_contents(app_path('Assistant/Agents/KanriAssistant.php')));
    }

    public function test_an_empty_answer_with_every_catalog_open_gets_no_notice(): void
    {
        $this->mock(SqlRunner::class, fn (MockInterface $mock) => $mock->shouldReceive('run')->once()->andReturn(
            ['ok' => true, 'row_count' => 0, 'truncated' => false, 'rows' => [], 'catalogs_visible' => array_map(fn ($catalog) => $catalog['name'], config('assistant_tables.catalogs'))]
        ));

        $answer = json_decode((string) (new QueryData($this->cut_leader, 'prueba-'.uniqid()))->handle(new Request(['sql' => 'select 1 from subitems', 'only_for_me' => true])), true);

        $this->assertArrayNotHasKey('closed_catalogs', $answer);
        $this->assertArrayNotHasKey('message', $answer);
    }
}
