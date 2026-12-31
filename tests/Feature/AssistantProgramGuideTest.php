<?php

namespace Tests\Feature;

use App\Assistant\Agents\KanriAssistant;
use App\Assistant\Tools\Query\QueryData;
use App\Mcp\Support\SqlGate;
use App\Mcp\Support\SqlRunner;
use App\Models\Collection;
use App\Models\MovementDetail;
use App\Models\Process;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\Productivity;
use App\Models\Rule;
use App\Models\Size;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;
use App\Models\User;
use App\Services\AssistantGuideService;
use App\Services\ProductionPlanService;
use App\Services\ProductivityDetailService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use Mockery\MockInterface;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * «Por programar» y «por reprogramar» de Gestión de producción en la guía de programación: de UNA colección, las consultas SQL dan lo
 * mismo que ProductionPlanService (la que usa la pantalla), con una programadora que tiene todos los procesos y con un líder de un
 * solo proceso.
 */
class AssistantProgramGuideTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private const PERMISSIONS = [
        'management.production.find', 'management.production.save', 'productivity.store', 'productivity.productivity_details.store', 'technical_sheets.production_orders.all', 'products.all',
        'movements.all', 'movements.find', 'productivity.all', 'productivity.find', 'productivity.productivity_details.all', 'collections.all',
    ];

    private Process $first;

    private Process $second;

    private Process $satellite;

    private Process $third;

    private int $collection;

    private int $other_collection;

    private Size $size;

    private Rule $rule;

    /** @var array<int, Productivity> */
    private array $shifts = [];

    private User $planner;

    private User $leader;

    private User $nobody;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        // Las notificaciones de crear lotes y fechas se procesan en cola: aquí no hacen falta y cada una tarda segundos
        Queue::fake();

        // Línea: PRIMERO → SEGUNDO → TERCERO y PRIMERO → SATELITE → TERCERO (el satélite abre una rama)
        $this->first = $this->process('ZTEST PG PRIMERO', ['productivity_measurement' => 'lots']);
        $this->second = $this->process('ZTEST PG SEGUNDO', ['productivity_measurement' => 'units']);
        $this->satellite = $this->process('ZTEST PG SATELITE', ['paragraph' => 'production_place']);
        $this->third = $this->process('ZTEST PG TERCERO');
        $this->second->before_processes()->sync([$this->first->id]);
        $this->satellite->before_processes()->sync([$this->first->id]);
        $this->third->before_processes()->sync([$this->second->id, $this->satellite->id]);

        $this->collection = $this->catalog('Collection', 'ZTEST COLECCION PG');
        $this->other_collection = $this->catalog('Collection', 'ZTEST OTRA COLECCION PG');
        $this->size = $this->make('Size', ['name' => 'ZTEST TALLA PG', 'description' => 'ZTEST', 'settings' => ['finished_product' => true]]);
        $this->rule = $this->make('Rule', ['name' => 'ZTEST REGLA PG', 'description' => null, 'settings' => ['capacities' => [['people' => 1, 'time' => 30, 'time_unit' => 'seg']]]]);

        $this->planner = $this->makeUser(self::PERMISSIONS);
        $this->planner->processes()->sync([$this->first->id, $this->second->id, $this->satellite->id, $this->third->id]);
        $this->leader = $this->makeUser(self::PERMISSIONS);
        $this->leader->processes()->sync([$this->first->id]);
        $this->nobody = $this->makeUser(self::PERMISSIONS);

        foreach ([$this->first, $this->second] as $process) {
            $this->shifts[$process->id] = $this->shift($process);
        }
    }

    private function process(string $name, array $settings = []): Process
    {
        return $this->make('Process', ['name' => $name, 'description' => 'ZTEST', 'settings' => $settings + [
            'subprocesses' => false, 'subprocess_flow' => 'sequence', 'in_technical_sheet' => true, 'in_production_order' => true, 'color' => null,
            'any_workstation' => false, 'reprocesses' => false, 'holding' => false,
        ]]);
    }

    private function shift(Process $process): Productivity
    {
        $shift = new Productivity;
        $shift->model_type = Process::class;
        $shift->model_id = $process->id;
        $shift->date = '2020-01-05';
        $shift->start_time = '08:00';
        $shift->end_time = '17:00';
        $shift->settings = ['goal_hour' => 100];
        $shift->save();

        return $shift;
    }

    /**
     * Una ficha de una colección con el estado de cada proceso en ella (aprobado si no se dice otra cosa).
     *
     * @param  array<int, string>  $statuses  id del proceso → estado en la ficha
     */
    private function sheet(string $code, int $collection, string $status = TechnicalSheet::APPROVED, array $statuses = []): TechnicalSheet
    {
        $product = $this->make('Product', ['code' => 'ZTPG'.$code, 'trademark_id' => $this->catalog('Trademark', 'ZTEST MARCA PG '.$code), 'subcategory_id' => $this->catalog('Subcategory', 'ZTEST SUBCATEGORIA PG '.$code)]);
        $sheet = $this->make('TechnicalSheet', [
            'product_id' => $product->id,
            'collection_id' => $collection,
            'garment_type_id' => $this->catalog('GarmentType', 'ZTEST TIPO PRENDA PG '.$code),
            'wash_tone_id' => $this->catalog('WashTone', 'ZTEST TONO PG '.$code),
            'boot_type_id' => $this->catalog('BootType', 'ZTEST BOTA PG '.$code),
            'status' => $status,
        ]);

        foreach ([$this->first, $this->second, $this->satellite, $this->third] as $process) {
            $this->make('TechnicalSheetDetail', ['technical_sheet_id' => $sheet->id, 'model_type' => Process::class, 'model_id' => $process->id, 'status' => $statuses[$process->id] ?? TechnicalSheetDetail::APPROVED]);
        }

        return $sheet;
    }

    /**
     * Un lote (letra de corte) de una ficha, con su curva.
     *
     * @return array{0: ProductionOrder, 1: ProductionOrderDetail}
     */
    private function lot(TechnicalSheet $sheet, string $cut, string $status = ProductionOrder::APPROVED, string $place = 'BLESS'): array
    {
        $order = $this->make('ProductionOrder', [
            'uuid' => (string) Str::uuid(), 'technical_sheet_id' => $sheet->id, 'consecutive' => 'ZT'.random_int(1000000, 9999999), 'production_place' => $place,
            'efficiency' => 85, 'cut' => $cut, 'width' => 1.6, 'pocket_fabric' => false, 'observation' => 'ZTEST', 'settings' => [], 'status' => $status,
        ]);
        $curve = $this->make('ProductionOrderDetail', ['production_order_id' => $order->id, 'model_type' => Product::class, 'model_id' => $sheet->product_id, 'destination' => 'NACIONAL']);
        $this->make('ProductionOrderDetailQuantities', ['production_order_detail_id' => $curve->id, 'size_id' => $this->size->id, 'quantity' => 10]);

        return [$order, $curve];
    }

    private function date(ProductionOrder $order, Process $process, ?string $date): void
    {
        $this->make('ProductionOrderDetail', ['production_order_id' => $order->id, 'model_type' => Process::class, 'model_id' => $process->id, 'destination' => null, 'settings' => ['date' => $date]]);
    }

    private function entry(ProductionOrderDetail $curve, Process $process, string $status): void
    {
        $movement = $this->make('Movement', ['model_type' => Process::class, 'model_id' => $process->id, 'production_order_detail_id' => $curve->id]);
        $this->make('MovementDetail', ['movement_id' => $movement->id, 'status' => $status]);
    }

    private function work(ProductionOrder $order, Process $process): void
    {
        $this->make('ProductivityDetail', [
            'productivity_id' => $this->shifts[$process->id]->id, 'model_type' => Process::class, 'model_id' => $process->id, 'production_order_id' => $order->id,
            'rule_id' => $this->rule->id, 'start' => '2020-01-05 08:00:00', 'settings' => ['scanned_at' => '2020-01-05 08:01:00'],
        ]);
    }

    /**
     * Los casos de la colección: lotes cancelados, de ficha pendiente, con el proceso sin aprobar, con y sin ingreso aprobado, con fecha
     * pasada con y sin trabajo, un proceso que no mide productividad y un lote de otra colección.
     */
    private function scenarios(): void
    {
        $ok = $this->sheet('OK', $this->collection);
        $pending_sheet = $this->sheet('PE', $this->collection, TechnicalSheet::PENDING);
        $unapproved = $this->sheet('NA', $this->collection, statuses: [$this->first->id => TechnicalSheetDetail::PENDING, $this->second->id => TechnicalSheetDetail::PENDING]);
        $other = $this->sheet('OT', $this->other_collection);

        $this->lot($ok, 'A');
        $this->lot($ok, 'B', ProductionOrder::CANCELLED);

        [, $curve] = $this->lot($ok, 'C');
        $this->entry($curve, $this->second, MovementDetail::APPROVED);
        $this->entry($curve, $this->third, MovementDetail::APPROVED);

        [, $curve] = $this->lot($ok, 'D');
        $this->entry($curve, $this->second, MovementDetail::PENDING);

        [, $curve] = $this->lot($ok, 'E', place: ProductionOrder::SATELITE);
        $this->entry($curve, $this->second, MovementDetail::APPROVED);

        [$order] = $this->lot($ok, 'F');
        $this->date($order, $this->first, '2020-01-10');

        [$order] = $this->lot($ok, 'G');
        $this->date($order, $this->first, '2020-01-10');
        $this->work($order, $this->first);

        [$order, $curve] = $this->lot($ok, 'H');
        $this->date($order, $this->first, '2020-01-10');
        $this->entry($curve, $this->first, MovementDetail::APPROVED);

        [$order] = $this->lot($ok, 'I');
        $this->date($order, $this->first, '2037-01-10');

        [$order] = $this->lot($ok, 'J');
        $this->date($order, $this->third, '2020-01-10');

        [$order] = $this->lot($ok, 'K');
        $this->date($order, $this->second, '2020-01-10');

        [$order] = $this->lot($ok, 'L');
        $this->date($order, $this->first, null);

        [$order] = $this->lot($ok, 'M', place: ProductionOrder::SATELITE);
        $this->date($order, $this->second, '2020-01-10');

        [$order] = $this->lot($ok, 'N');
        $this->date($order, $this->third, '2037-01-10');

        $this->lot($pending_sheet, 'A');

        [, $curve] = $this->lot($unapproved, 'A');
        $this->entry($curve, $this->second, MovementDetail::APPROVED);

        // Otra colección: no debe aparecer en las listas de la primera
        [$order] = $this->lot($other, 'A');
        $this->date($order, $this->first, '2020-01-10');
        $this->lot($other, 'B');
    }

    private function named(string $name): string
    {
        preg_match_all('/^### (\w+)[^\n]*\n.*?```sql\n(.*?)```/ms', file_get_contents(resource_path('assistant/guias/programacion.md')), $matches, PREG_SET_ORDER);

        return collect($matches)->mapWithKeys(fn (array $match) => [$match[1] => $match[2]])[$name];
    }

    private function excluded(Process $process): string
    {
        return app(ProductivityDetailService::class)->excludedPlaces($process)[0] ?? 'NINGUNO';
    }

    /**
     * Lotes de la prueba que devuelve una consulta de la guía para un proceso y una colección, con el usuario dado.
     *
     * @return array<int, string>
     */
    private function sqlRefs(User $user, string $query, Process $process, ?int $collection = null): array
    {
        $sql = str_replace(
            ['[PROCESO_ID]', '[LUGAR_EXCLUIDO]', '[HOY]', '[COLECCION_ID]'],
            [(string) $process->id, $this->excluded($process), now()->format('Y-m-d'), (string) ($collection ?? $this->collection)],
            $this->named($query)
        );
        $prepared = app(SqlGate::class)->prepare($user, $sql);

        return collect(Productivity::fromQuery($prepared['sql'])->map(fn ($row) => $row->getAttributes()))
            ->pluck('Referencia')
            ->filter(fn ($reference) => str_starts_with($reference, 'ZTPG'))
            ->sort()
            ->values()
            ->all();
    }

    /** @return array<int, string> */
    private function serviceReady(Process $process, ?int $collection = null): array
    {
        return collect(collect(app(ProductionPlanService::class)->readyReferences($collection ?? $this->collection))->firstWhere('process_id', $process->id)['references'] ?? [])
            ->pluck('reference')
            ->sort()
            ->values()
            ->all();
    }

    /** @return array<int, string> */
    private function serviceUnworked(Process $process, ?int $collection = null): array
    {
        // El panel «Reprogramar» solo lista las fechas sin trabajar; las de trabajo a medias (naranja) son un aviso y no se reprograman
        return collect(app(ProductionPlanService::class)->unworkedDates($collection ?? $this->collection))
            ->where('process_id', $process->id)
            ->where('status', ProductionPlanService::UNWORKED)
            ->pluck('reference')
            ->sort()
            ->values()
            ->all();
    }

    public function test_to_program_matches_the_screen_for_every_covered_process_of_the_collection(): void
    {
        $this->scenarios();

        foreach ([$this->first, $this->second, $this->third] as $process) {
            $expected = $this->serviceReady($process);

            $this->assertNotEmpty($expected, "{$process->name} tiene lotes por programar en la prueba");
            $this->assertSame($expected, $this->sqlRefs($this->planner, 'por_programar_proceso', $process), "por programar de {$process->name}");
        }

        $this->assertSame(
            ['ZTPGOK-C'],
            $this->sqlRefs($this->planner, 'por_programar_proceso', $this->second),
            'segundo proceso: solo con ingreso aprobado, sin fecha, sin cancelados, de ficha pendiente o con el proceso sin aprobar, y sin los de satélite'
        );

        $first = $this->sqlRefs($this->planner, 'por_programar_proceso', $this->first);

        foreach (['ZTPGOK-B', 'ZTPGOK-F', 'ZTPGOK-G', 'ZTPGOK-H', 'ZTPGOK-I', 'ZTPGPE-A', 'ZTPGNA-A', 'ZTPGOT-A', 'ZTPGOT-B'] as $left_out) {
            $this->assertNotContains($left_out, $first);
        }

        foreach (['ZTPGOK-A', 'ZTPGOK-L', 'ZTPGOK-E'] as $listed) {
            $this->assertContains($listed, $first);
        }
    }

    public function test_the_lists_are_of_the_chosen_collection_only(): void
    {
        $this->scenarios();

        $this->assertSame(['ZTPGOT-B'], $this->sqlRefs($this->planner, 'por_programar_proceso', $this->first, $this->other_collection));
        $this->assertSame($this->serviceReady($this->first, $this->other_collection), $this->sqlRefs($this->planner, 'por_programar_proceso', $this->first, $this->other_collection));
        $this->assertSame(['ZTPGOT-A'], $this->sqlRefs($this->planner, 'por_reprogramar_proceso', $this->first, $this->other_collection));
        $this->assertSame($this->serviceUnworked($this->first, $this->other_collection), $this->sqlRefs($this->planner, 'por_reprogramar_proceso', $this->first, $this->other_collection));
        $this->assertNotContains('ZTPGOT-A', $this->sqlRefs($this->planner, 'por_reprogramar_proceso', $this->first));
    }

    public function test_the_place_of_production_decides_which_lots_pass_through_a_process(): void
    {
        $this->scenarios();

        $this->assertSame('SATELITE', $this->excluded($this->second));
        $this->assertSame('NINGUNO', $this->excluded($this->first));

        $this->assertNotContains('ZTPGOK-E', $this->sqlRefs($this->planner, 'por_programar_proceso', $this->second), 'un lote de satélite no pasa por el segundo proceso');
        $this->assertContains('ZTPGOK-E', $this->sqlRefs($this->planner, 'por_programar_proceso', $this->first), 'pero sí por el primero');
    }

    public function test_to_reprogram_matches_the_screen_and_leaves_out_what_was_worked_or_does_not_measure(): void
    {
        $this->scenarios();

        foreach ([$this->first, $this->second, $this->third] as $process) {
            $this->assertSame($this->serviceUnworked($process), $this->sqlRefs($this->planner, 'por_reprogramar_proceso', $process), "por reprogramar de {$process->name}");
        }

        $this->assertSame(['ZTPGOK-F'], $this->sqlRefs($this->planner, 'por_reprogramar_proceso', $this->first), 'fecha pasada sin trabajo; con trabajo, con ingreso o futura no salen');
        $this->assertSame(['ZTPGOK-K'], $this->sqlRefs($this->planner, 'por_reprogramar_proceso', $this->second), 'el lote de satélite no pasa por el segundo proceso');
        $this->assertSame([], $this->sqlRefs($this->planner, 'por_reprogramar_proceso', $this->third), 'un proceso que no mide productividad no tiene por reprogramar');
    }

    public function test_the_first_process_leader_sees_his_own_lists_like_the_screen(): void
    {
        $this->scenarios();

        $this->assertSame($this->serviceReady($this->first), $this->sqlRefs($this->leader, 'por_programar_proceso', $this->first));
        $this->assertSame($this->serviceUnworked($this->first), $this->sqlRefs($this->leader, 'por_reprogramar_proceso', $this->first));
        $this->assertNotEmpty($this->sqlRefs($this->leader, 'por_reprogramar_proceso', $this->first));
    }

    public function test_what_a_person_without_that_process_cannot_see_is_never_a_false_list(): void
    {
        $this->scenarios();

        // Sin el proceso asignado no se ven sus ingresos ni su trabajo: por programar queda vacío y por reprogramar no inventa fechas sin trabajar
        $this->assertSame([], $this->sqlRefs($this->leader, 'por_programar_proceso', $this->second), 'el segundo proceso necesita ver sus ingresos');
        $this->assertNotEmpty($this->serviceReady($this->second));
        $this->assertSame([], $this->sqlRefs($this->leader, 'por_reprogramar_proceso', $this->second), 'sin ver el proceso, ninguna fecha pasa por «sin trabajar»');
        $this->assertNotEmpty($this->serviceUnworked($this->second));

        // Sin procesos asignados, el primer proceso sigue completo (no usa ingresos)
        $this->assertSame($this->serviceReady($this->first), $this->sqlRefs($this->nobody, 'por_programar_proceso', $this->first));
        $this->assertSame([], $this->sqlRefs($this->nobody, 'por_reprogramar_proceso', $this->first));
    }

    public function test_the_recent_collections_are_the_newest_with_approved_or_in_review_sheets(): void
    {
        $recent = [];

        foreach (['C12098', 'C32099', 'C22099', 'C72097'] as $name) {
            $id = $this->catalog('Collection', $name);
            $this->sheet('R'.$name, $id);
            $recent[] = $id;
        }

        // Una colección más nueva pero sin fichas fuera de pendiente no se ofrece
        $empty = $this->catalog('Collection', 'C92099');
        $this->sheet('RVACIA', $empty, TechnicalSheet::PENDING);

        $by_name = str_replace('[NOMBRE_COLECCION]', 'C32099', $this->named('coleccion_por_nombre'));
        $found = Productivity::fromQuery(app(SqlGate::class)->prepare($this->planner, $by_name)['sql'])->map(fn ($row) => $row->getAttributes());
        $this->assertCount(1, $found);
        $this->assertSame(Collection::where('name', 'C32099')->value('id'), (int) $found->first()['Id'], 'el id de la colección elegida sale de su código');

        $prepared = app(SqlGate::class)->prepare($this->planner, $this->named('colecciones_recientes'));
        $rows = collect(Productivity::fromQuery($prepared['sql'])->map(fn ($row) => $row->getAttributes()))->pluck('Colección')->all();

        $this->assertCount(4, $rows);
        $this->assertSame(['C32099', 'C22099', 'C12098', 'C72097'], array_slice($rows, 0, 4), 'por año y correría, de la más nueva a la más vieja');
        $this->assertNotContains('C92099', $rows);
    }

    public function test_an_empty_answer_of_a_person_without_processes_says_why(): void
    {
        $sql = $this->named('por_reprogramar_proceso');

        $this->mock(SqlRunner::class, fn (MockInterface $mock) => $mock->shouldReceive('run')->twice()->andReturn(['ok' => true, 'row_count' => 0, 'truncated' => false, 'rows' => []]));

        $without = json_decode((string) (new QueryData($this->nobody, 'prueba-'.uniqid()))->handle(new Request(['sql' => $sql, 'only_for_me' => true])), true);
        $this->assertTrue($without['scope_notice']);
        $this->assertStringContainsString('NO significa que no haya nada', $without['message']);

        $with = json_decode((string) (new QueryData($this->leader, 'prueba-'.uniqid()))->handle(new Request(['sql' => $sql, 'only_for_me' => true])), true);
        $this->assertArrayNotHasKey('scope_notice', $with, 'con procesos asignados un vacío es un vacío');
    }

    public function test_a_pending_lot_is_programmed_without_approving_it_first(): void
    {
        $guide = app(AssistantGuideService::class)->guide('programacion');

        $this->assertStringNotContainsString('Un lote pendiente no se programa', $guide);
        $this->assertStringNotContainsString('lote pendiente → ofrece aprobarlo', $guide);
        $this->assertStringNotContainsString('Solo programar los aprobados', $guide);
        $this->assertStringContainsString('opciones «Aprobar y luego programar» y «Programar sin aprobar»', $guide);
        $this->assertStringContainsString('Un lote pendiente SÍ se programa sin aprobarlo antes', $guide);
        $this->assertStringNotContainsString('depends_on', $guide);
    }

    public function test_the_card_asking_where_to_program_only_appears_when_the_person_can_do_both(): void
    {
        $both = (new KanriAssistant($this->makeUser(['management.production.find', 'productivity.store', 'productivity.productivity_details.store'])))->instructions();
        $management = (new KanriAssistant($this->makeUser(['management.production.save'])))->instructions();
        $shift = (new KanriAssistant($this->makeUser(['productivity.store', 'productivity.productivity_details.store'])))->instructions();
        $neither = (new KanriAssistant($this->makeUser(['assistant.chat'])))->instructions();

        $this->assertStringContainsString('¿Dónde quieres programar los lotes de [proceso]?', $both);
        $this->assertStringContainsString('opciones «Gestión de producción» (descripción «Ponerles fecha en [proceso]») y «Un turno» (descripción «Lo que se trabaja ese día en [proceso]»)', $both);
        $this->assertStringContainsString('UNA sola llamada a ask_clarification, que es la única ronda que tienes, con DOS preguntas en la misma tarjeta', $both);
        $this->assertStringContainsString('only_if la pregunta 1 con la opción «Gestión de producción»', $both);

        $this->assertStringNotContainsString('¿Dónde quieres programar', $management);
        $this->assertStringContainsString('se refiere a Gestión de producción', $management);
        $this->assertStringContainsString('por_programar_proceso', $management);

        $this->assertStringNotContainsString('¿Dónde quieres programar', $shift);
        $this->assertStringContainsString('se refiere al turno de un proceso', $shift);
        $this->assertStringNotContainsString('se trabaja por colección', $shift);

        $this->assertStringNotContainsString('Programar: cuando la persona dice', $neither);

        foreach ([$both, $management] as $text) {
            $this->assertStringContainsString('se trabaja por colección', $text);
            $this->assertStringContainsString('colecciones_recientes', $text);
            $this->assertStringContainsString('coleccion_por_nombre', $text);
            $this->assertStringContainsString('Solo se permite UNA ronda de aclaración: la colección va en esa misma tarjeta', $text);
            $this->assertStringContainsString('La colección SIEMPRE la elige la persona: nunca la supongas', $text);
            $this->assertStringContainsString('no ejecutes por_programar_proceso ni por_reprogramar_proceso antes de que elija', $text);
            $this->assertStringContainsString('úsala en el resto de la conversación sin volver a preguntar', $text);
            $this->assertStringContainsString('el título de cada tabla dice la colección', $text);
        }

        foreach ([$both, $shift] as $text) {
            $this->assertStringContainsString('todavía no está disponible', $text, 'programar el turno desde el chat aún no existe: dice que se hace en pantalla, sin «no puedo» a secas');
        }

        // Con el permiso de programar lotes ya no dice que no se pueden poner fechas; sin él lo explica con palabras simples
        $this->assertStringContainsString('propose_action con schedule_lot o unschedule_lot', $management);
        $this->assertStringNotContainsString('Poner la fecha desde el chat todavía no está disponible', $management);
        $this->assertStringContainsString('requiere un permiso que esta persona no tiene', $both);
        $this->assertStringNotContainsString('propose_action con schedule_lot o unschedule_lot', $both);
    }

    public function test_the_guide_asks_for_the_collection_and_does_not_build_lists_for_processes_it_does_not_cover(): void
    {
        $guide = file_get_contents(resource_path('assistant/guias/programacion.md'));

        $this->assertStringContainsString('Gestión de producción se trabaja POR COLECCIÓN', $guide);
        $this->assertStringContainsString('Si la frase ya la nombra', $guide);
        $this->assertStringContainsString('NUNCA la supongas (ni «la más reciente»): la elige la persona', $guide);
        $this->assertStringContainsString('termina ahí y espera la respuesta', $guide);
        $this->assertStringContainsString('las dos preguntas van en LA MISMA tarjeta', $guide);
        $this->assertStringContainsString('nunca se pregunta la colección en una segunda tarjeta', $guide);
        $this->assertStringContainsString('La persona también puede escribir otra', $guide);
        $this->assertStringContainsString('la colección no va como columna', $guide);
        $this->assertStringNotContainsString('`Colección`, `Referencia`', $guide);

        $this->assertStringContainsString('SATELITE como proceso todavía no está cubierto', $guide);
        $this->assertStringContainsString('esa lista por ahora se consulta en la pantalla de Gestión de producción', $guide);
        $this->assertStringContainsString('no armes una lista con la regla incompleta', $guide);
    }

    public function test_references_read_from_an_image_are_transcribed_verified_and_kept_in_the_text(): void
    {
        $rule = (new KanriAssistant($this->makeUser(['management.production.save'])))->instructions();
        $guide = file_get_contents(resource_path('assistant/guias/programacion.md'));

        foreach ([$rule, $guide] as $text) {
            $this->assertStringContainsString('verificar_referencias', $text);
            $this->assertStringContainsString('lista final', $text);
            $this->assertStringContainsString('lotes con corte', $text);
            $this->assertStringContainsString('nunca elijas un corte por tu cuenta', $text);
        }

        $this->assertStringContainsString('pide la lista en texto o una imagen más clara', $rule);
        $this->assertStringContainsString('nunca digas que no la ves', $rule);
        $this->assertStringContainsString('inline hasta 10 filas, modal si son más', $guide);
        $this->assertStringContainsString('NUNCA lo preguntes en texto', $rule);
        $this->assertStringContainsString('UNA sola llamada a ask_clarification', $rule);
        $this->assertStringContainsString('Lo que falta se pregunta con UNA tarjeta, nunca en texto', $guide);
        $this->assertStringContainsString('No le digas que escriba sin adjuntos', $guide);
        $this->assertStringContainsString('Nunca respondas «no veo la lista» si ya la transcribiste', $guide);
        $this->assertStringContainsString('no se proponen tarjetas', $guide);
        $this->assertStringNotContainsString('una tarjeta por mensaje', $guide);
        $this->assertStringNotContainsString('una tarjeta por mensaje', $rule);
    }

    public function test_the_reference_check_query_returns_each_lot_with_status_and_date_and_leaves_out_missing_references(): void
    {
        $sheet = $this->sheet('VRA', $this->collection);
        [$approved] = $this->lot($sheet, 'A');
        [$pending] = $this->lot($sheet, 'B', ProductionOrder::PENDING);
        [$cancelled] = $this->lot($sheet, 'C', ProductionOrder::CANCELLED);
        $this->date($approved, $this->first, '2037-03-02');

        $sql = str_replace(
            ['[PROCESO_ID]', '[REFERENCIAS]'],
            [(string) $this->first->id, "'ZTPGVRA', 'ZTPGNOEXISTE'"],
            $this->named('verificar_referencias')
        );
        $rows = collect(Productivity::fromQuery(app(SqlGate::class)->prepare($this->planner, $sql)['sql'])->map(fn ($row) => $row->getAttributes()));

        $this->assertSame(['A', 'B', 'C'], $rows->pluck('Corte')->all());
        $this->assertSame([ProductionOrder::APPROVED, ProductionOrder::PENDING, ProductionOrder::CANCELLED], $rows->pluck('Estado del lote')->all());
        $this->assertSame(['2037-03-02', null, null], $rows->pluck('Fecha en el proceso')->all());
        $this->assertNotContains('ZTPGNOEXISTE', $rows->pluck('Referencia')->all(), 'una referencia que no existe no devuelve filas');
    }
}
