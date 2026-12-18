<?php

namespace Tests\Feature;

use App\Ai\Agents\KanriAssistant;
use App\Mcp\McpFailure;
use App\Models\MovementDetail;
use App\Models\Permission;
use App\Models\Process;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;
use App\Models\User;
use App\Services\AssistantActionService;
use App\Services\AssistantActionTicket;
use App\Services\AssistantChatService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Ai\Models\ConversationMessage;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Blessi programa, reprograma y quita la fecha de un lote en un proceso de Gestión de producción (etapa 2a): Blessi manda el lote, el
 * proceso y la fecha; Kanri arma el cuerpo de POST /management/production/save con solo el detalle de ese proceso, y la confirmación
 * ejecuta la misma ruta de la pantalla con el origen «Asistente».
 */
class AssistantLotActionTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private const DAY = '2037-06-20';

    private User $user;

    private string $conversation_id;

    private Process $first;

    private Process $second;

    private TechnicalSheet $sheet;

    private ProductionOrder $order;

    private ProductionOrderDetail $curve;

    private string $reference;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        Queue::fake();
        Carbon::setTestNow(Carbon::parse('2037-06-01 09:00:00'));

        $this->first = $this->process('ZTEST LOTE PRIMERO');
        $this->second = $this->process('ZTEST LOTE SEGUNDO');
        $this->second->before_processes()->sync([$this->first->id]);

        $size = $this->make('Size', ['name' => 'ZTEST TALLA LOTE', 'description' => 'ZTEST', 'settings' => ['finished_product' => true]]);
        $product = $this->make('Product', ['code' => 'ZTAL'.random_int(100, 999), 'trademark_id' => $this->catalog('Trademark', 'ZTEST MARCA AL'), 'subcategory_id' => $this->catalog('Subcategory', 'ZTEST SUBCATEGORIA AL')]);
        $this->sheet = $this->make('TechnicalSheet', [
            'product_id' => $product->id,
            'collection_id' => $this->catalog('Collection', 'ZTEST COLECCION AL'),
            'garment_type_id' => $this->catalog('GarmentType', 'ZTEST TIPO PRENDA AL'),
            'wash_tone_id' => $this->catalog('WashTone', 'ZTEST TONO AL'),
            'boot_type_id' => $this->catalog('BootType', 'ZTEST BOTA AL'),
            'status' => TechnicalSheet::APPROVED,
        ]);

        foreach ([$this->first, $this->second] as $process) {
            $this->make('TechnicalSheetDetail', ['technical_sheet_id' => $this->sheet->id, 'model_type' => Process::class, 'model_id' => $process->id, 'status' => TechnicalSheetDetail::APPROVED]);
        }

        $this->order = $this->lot('A');
        $this->reference = $product->code.'-A';
        $this->curve = $this->make('ProductionOrderDetail', ['production_order_id' => $this->order->id, 'model_type' => Product::class, 'model_id' => $product->id, 'destination' => 'NACIONAL']);
        $this->make('ProductionOrderDetailQuantities', ['production_order_detail_id' => $this->curve->id, 'size_id' => $size->id, 'quantity' => 40]);

        Permission::firstOrCreate(['name' => 'assistant.chat.write'], ['title' => 'ZTEST ESCRIBIR CON BLESS', 'description' => 'ZTEST']);
        $this->user = $this->makeUser(['assistant.chat', 'assistant.chat.write', 'management.production.save']);
        $this->actingAs($this->user, 'sanctum');
        $this->conversation_id = (new AssistantChatService)->startConversation($this->user, 'Programa el lote');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function process(string $name, array $settings = []): Process
    {
        return $this->make('Process', ['name' => $name, 'description' => 'ZTEST', 'settings' => $settings + [
            'subprocesses' => false, 'subprocess_flow' => 'sequence', 'in_technical_sheet' => true, 'in_production_order' => true, 'color' => null,
            'any_workstation' => false, 'reprocesses' => false, 'holding' => false,
        ]]);
    }

    private function lot(string $cut, string $status = ProductionOrder::APPROVED, string $place = 'BLESS'): ProductionOrder
    {
        $order = $this->make('ProductionOrder', [
            'uuid' => (string) Str::uuid(), 'technical_sheet_id' => $this->sheet->id, 'consecutive' => 'ZT'.random_int(1000000, 9999999), 'production_place' => $place,
            'efficiency' => 85, 'cut' => $cut, 'width' => 1.6, 'pocket_fabric' => false, 'observation' => 'ZTEST', 'priority' => 3, 'settings' => [], 'status' => $status,
        ]);
        $order->color()->sync([$this->catalog('Color', 'ZTEST COLOR AL '.$cut)]);

        return $order;
    }

    private function actions(): AssistantActionService
    {
        return app(AssistantActionService::class);
    }

    /**
     * @return array{message: ConversationMessage, card: array<string, mixed>}
     */
    private function proposed(string $action, array $data, ?User $user = null): array
    {
        $run_id = (string) Str::uuid();

        $this->actions()->propose($user ?? $this->user, $run_id, $this->conversation_id, $action, $data);

        $message = ConversationMessage::query()->create([
            'id' => (string) Str::orderedUuid(),
            'conversation_id' => $this->conversation_id,
            'participant_type' => 'user',
            'participant_id' => ($user ?? $this->user)->id,
            'agent' => 'KanriAssistant',
            'role' => 'assistant',
            'content' => 'Revisa la tarjeta.',
            'attachments' => [],
            'steps' => [['content' => 'Revisa la tarjeta.', 'tool_calls' => [], 'reasoning' => '', 'replay_blocks' => []]],
            'usage' => [],
            'meta' => [],
            'status' => 'completed',
        ]);
        $attached = $this->actions()->attach($run_id, $this->conversation_id);

        return ['message' => $message->refresh(), 'card' => $attached['action']];
    }

    private function schedule(array $extra = []): array
    {
        return $this->proposed('schedule_lot', $extra + ['reference' => $this->reference, 'process' => 'ztest lote primero', 'date' => self::DAY]);
    }

    private function confirm(ConversationMessage $message, array $card, ?User $as = null)
    {
        $route = Route::getRoutes()->getByAction('App\\Http\\Controllers\\AssistantChatController@confirm');

        return $this->actingAs($as ?? $this->user, 'sanctum')->postJson('/'.str_replace('{message_id}', $message->id, $route->uri()), ['ticket' => $card['ticket']]);
    }

    private function failure(callable $callback): string
    {
        try {
            $callback();
        } catch (McpFailure $failure) {
            return json_encode($failure->payload, JSON_UNESCAPED_UNICODE);
        }

        $this->fail('Debió rechazar la propuesta');
    }

    private function detail(Process $process, ?ProductionOrder $order = null): ?ProductionOrderDetail
    {
        return ProductionOrderDetail::where('production_order_id', ($order ?? $this->order)->id)->where('model_type', Process::class)->where('model_id', $process->id)->first();
    }

    private function storeDate(Process $process, string $date, ?ProductionOrder $order = null): ProductionOrderDetail
    {
        return $this->make('ProductionOrderDetail', ['production_order_id' => ($order ?? $this->order)->id, 'model_type' => Process::class, 'model_id' => $process->id, 'destination' => null, 'settings' => ['date' => $date]]);
    }

    public function test_scheduling_a_lot_without_a_date_builds_the_card_and_confirming_saves_it_with_the_assistant_origin(): void
    {
        ['message' => $message, 'card' => $card] = $this->schedule();

        $this->assertSame('lot_schedule', $card['kind']);
        $this->assertSame('Programar lote', $card['title']);
        $this->assertSame('Programar', $card['confirm_label']);
        $this->assertSame($this->reference.' · ZTEST LOTE PRIMERO', $card['reference']);
        $this->assertSame('Colección ZTEST COLECCION AL', $card['detail']);
        $this->assertSame('sin fecha', $card['from']);
        $this->assertSame('sábado 20 de junio', $card['to']);
        $this->assertContains('Se notificará la programación a otras personas.', $card['summary']);
        $this->assertSame("Listo: {$this->reference} quedó programado en ZTEST LOTE PRIMERO para el sábado 20 de junio.", $card['done']);
        $this->assertNull($this->detail($this->first), 'proponer no guarda nada');

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');

        $detail = $this->detail($this->first);
        $this->assertSame(self::DAY, $detail->settings->date);
        $this->assertSame('assistant', $detail->audits()->latest('id')->first()->origin);
        $this->assertSame($card['done'], $message->fresh()->meta['action']['result']);
    }

    public function test_rescheduling_changes_the_date_and_shows_the_one_before(): void
    {
        $this->storeDate($this->first, '2037-06-18');

        ['message' => $message, 'card' => $card] = $this->schedule();

        $this->assertSame('Reprogramar lote', $card['title']);
        $this->assertSame('Reprogramar', $card['confirm_label']);
        $this->assertSame('jueves 18 de junio', $card['from']);
        $this->assertSame('sábado 20 de junio', $card['to']);
        $this->assertStringContainsString('quedó reprogramado', $card['done']);

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');

        $this->assertSame(self::DAY, $this->detail($this->first)->settings->date);
        $this->assertSame(1, ProductionOrderDetail::where('production_order_id', $this->order->id)->where('model_type', Process::class)->count(), 'la fila del proceso es única');
    }

    public function test_removing_the_date_leaves_it_empty(): void
    {
        $this->storeDate($this->first, '2037-06-18');

        ['message' => $message, 'card' => $card] = $this->proposed('unschedule_lot', ['reference' => $this->reference, 'process' => 'ZTEST LOTE PRIMERO']);

        $this->assertSame('lot_unschedule', $card['kind']);
        $this->assertSame('Quitar fecha', $card['title']);
        $this->assertSame('jueves 18 de junio', $card['from']);
        $this->assertSame('sin fecha', $card['to']);
        $this->assertSame("Listo: a {$this->reference} se le quitó la fecha de ZTEST LOTE PRIMERO.", $card['done']);

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');

        $this->assertNull($this->detail($this->first)->settings->date);
        $this->assertSame('assistant', $this->detail($this->first)->audits()->latest('id')->first()->origin);
    }

    public function test_the_payload_is_only_the_id_and_the_process_detail_and_nothing_else_changes(): void
    {
        $before = ProductionOrder::find($this->order->id)->only(['technical_sheet_id', 'cut', 'status', 'production_place', 'supplier_id', 'priority']);
        $color = $this->order->color()->first()->id;
        $curve = $this->curve->production_order_detail_quantities()->pluck('quantity', 'size_id')->all();

        ['message' => $message, 'card' => $card] = $this->schedule();

        $data = app(AssistantActionTicket::class)->peek($card['ticket'], $this->user)['data'];

        $this->assertSame(['id', 'production_order_details'], array_keys($data));
        $this->assertSame($this->order->id, $data['id']);
        $this->assertCount(1, $data['production_order_details']);
        $this->assertSame(['id', 'model_type', 'model_id', 'destination', 'settings'], array_keys($data['production_order_details'][0]));
        $this->assertSame(Process::class, $data['production_order_details'][0]['model_type']);
        $this->assertSame($this->first->id, $data['production_order_details'][0]['model_id']);
        $this->assertSame(['date' => self::DAY], $data['production_order_details'][0]['settings']);

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');

        $this->assertEquals($before, ProductionOrder::find($this->order->id)->only(array_keys($before)));
        $this->assertSame($color, $this->order->color()->first()->id);
        $this->assertSame($curve, $this->curve->production_order_detail_quantities()->pluck('quantity', 'size_id')->all());
    }

    public function test_a_pending_lot_says_it_must_be_approved_first(): void
    {
        $this->order->forceFill(['status' => ProductionOrder::PENDING])->save();

        $text = $this->failure(fn () => $this->schedule());

        $this->assertStringContainsString('primero hay que aprobarlo', $text);
        $this->assertStringContainsString('¿Lo apruebo y luego le pongo la fecha?', $text);
        $this->assertStringContainsString('propón primero approve_lot', $text);
    }

    public function test_a_cancelled_lot_is_not_scheduled(): void
    {
        $this->order->forceFill(['status' => ProductionOrder::CANCELLED])->save();

        $this->assertStringContainsString('cancelado', $this->failure(fn () => $this->schedule()));
    }

    public function test_a_process_already_worked_cannot_change_its_date(): void
    {
        $this->storeDate($this->first, '2037-06-18');
        $movement = $this->make('Movement', ['model_type' => Process::class, 'model_id' => $this->first->id, 'production_order_detail_id' => $this->curve->id]);
        $this->make('MovementDetail', ['movement_id' => $movement->id, 'status' => MovementDetail::APPROVED]);

        $this->assertStringContainsString('ya se trabajó en '.$this->first->name, $this->failure(fn () => $this->schedule()));
    }

    public function test_a_past_date_is_rejected(): void
    {
        $this->assertStringContainsString('La fecha ya pasó', $this->failure(fn () => $this->schedule(['date' => '2037-05-30'])));
    }

    public function test_a_date_before_the_saved_date_of_the_previous_process_is_rejected(): void
    {
        $this->storeDate($this->first, '2037-06-25');

        $text = $this->failure(fn () => $this->proposed('schedule_lot', ['reference' => $this->reference, 'process' => $this->second->name, 'date' => '2037-06-24']));

        $this->assertStringContainsString('no puede ser anterior a la fecha de programación del proceso '.$this->first->name, $text);
    }

    public function test_the_same_date_says_there_is_nothing_to_change(): void
    {
        $this->storeDate($this->first, self::DAY);

        $this->assertStringContainsString('ya tiene esa fecha', $this->failure(fn () => $this->schedule()));
        $this->assertStringContainsString('no tiene fecha en ZTEST LOTE SEGUNDO', $this->failure(fn () => $this->proposed('unschedule_lot', ['reference' => $this->reference, 'process' => $this->second->name])));
    }

    public function test_the_date_is_never_assumed(): void
    {
        $this->assertStringContainsString('nunca propongas una fecha supuesta', $this->failure(fn () => $this->schedule(['date' => 'el lunes'])));
        $this->assertStringContainsString('nunca propongas una fecha supuesta', $this->failure(fn () => $this->proposed('schedule_lot', ['reference' => $this->reference, 'process' => $this->first->name])));
    }

    public function test_a_lot_of_the_satellite_does_not_go_through_the_process_of_the_company(): void
    {
        $satellite = $this->process('ZTEST LOTE SATELITE', ['paragraph' => 'production_place']);
        $satellite->before_processes()->sync([$this->first->id]);
        $supplier = $this->make('Supplier', ['name' => 'ZTEST PROVEEDOR AL', 'description' => 'ZTEST', 'settings' => ['supplier_type' => null]]);
        $this->order->forceFill(['production_place' => 'SATELITE', 'supplier_id' => $supplier->id])->save();

        $this->assertStringContainsString('se produce en satélite: no pasa por '.$this->second->name, $this->failure(fn () => $this->proposed('schedule_lot', ['reference' => $this->reference, 'process' => $this->second->name, 'date' => self::DAY])));
        $this->proposed('schedule_lot', ['reference' => $this->reference, 'process' => $this->first->name, 'date' => self::DAY]);
    }

    public function test_if_someone_changed_the_date_of_that_process_before_confirming_it_is_rejected(): void
    {
        ['message' => $message, 'card' => $card] = $this->schedule();

        $this->storeDate($this->first, '2037-06-22');

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'error');

        $this->assertSame('2037-06-22', $this->detail($this->first)->settings->date, 'no se pisó lo de la otra persona');
        $this->assertStringContainsString('cambió después de proponerlo', $message->fresh()->meta['action']['result']);
    }

    public function test_if_someone_changed_the_status_of_the_lot_before_confirming_it_is_rejected(): void
    {
        ['message' => $message, 'card' => $card] = $this->schedule();

        $this->order->forceFill(['status' => ProductionOrder::CANCELLED])->save();

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'error');
        $this->assertNull($this->detail($this->first));
    }

    public function test_if_someone_changed_the_priority_of_the_lot_the_confirmation_still_works(): void
    {
        ['message' => $message, 'card' => $card] = $this->schedule();

        $this->order->forceFill(['priority' => 5])->save();

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');

        $this->assertSame(self::DAY, $this->detail($this->first)->settings->date);
        $this->assertSame(5, (int) ProductionOrder::find($this->order->id)->priority, 'la prioridad de la otra persona sigue');
    }

    public function test_without_the_permission_the_action_is_not_offered_nor_proposed(): void
    {
        $without = $this->makeUser(['assistant.chat', 'assistant.chat.write', 'management.production.find']);

        $this->assertArrayNotHasKey('schedule_lot', $this->actions()->enabledFor($without));
        $this->assertArrayNotHasKey('unschedule_lot', $this->actions()->enabledFor($without));
        $this->assertArrayHasKey('schedule_lot', $this->actions()->enabledFor($this->user));

        $text = $this->failure(fn () => $this->proposed('schedule_lot', ['reference' => $this->reference, 'process' => $this->first->name, 'date' => self::DAY], $without));
        $this->assertStringContainsString('no tiene permiso para programar fechas de lotes', $text);
        $this->assertNull($this->detail($this->first));

        $with = (new KanriAssistant($this->user))->instructions();
        $none = (new KanriAssistant($without))->instructions();

        $this->assertStringContainsString('Lotes en Gestión de producción (propose_action con approve_lot, schedule_lot o unschedule_lot)', $with);
        $this->assertStringNotContainsString('schedule_lot o unschedule_lot', $none);
    }

    private function approve(array $extra = []): array
    {
        return $this->proposed('approve_lot', $extra + ['reference' => $this->reference]);
    }

    private function setStatus(string $status): void
    {
        ProductionOrder::whereKey($this->order->id)->update(['status' => $status]);
        $this->order->refresh();
    }

    private function pending(): void
    {
        $this->setStatus(ProductionOrder::PENDING);
    }

    public function test_approving_a_pending_lot_builds_the_card_and_confirming_approves_it_with_the_assistant_origin(): void
    {
        $this->pending();

        ['message' => $message, 'card' => $card] = $this->approve();

        $this->assertSame('lot_approve', $card['kind']);
        $this->assertSame('Aprobar lote', $card['title']);
        $this->assertSame('Aprobar', $card['confirm_label']);
        $this->assertSame($this->reference, $card['reference'], 'la tarjeta siempre muestra el corte');
        $this->assertSame('Colección ZTEST COLECCION AL', $card['detail']);
        $this->assertSame('Pendiente', $card['from']);
        $this->assertSame('Aprobado', $card['to']);
        $this->assertContains('Se notificará el cambio de estado a otras personas.', $card['summary']);
        $this->assertSame("Listo: {$this->reference} quedó aprobado.", $card['done']);
        $this->assertSame(ProductionOrder::PENDING, $this->order->fresh()->status, 'proponer no guarda nada');

        $data = app(AssistantActionTicket::class)->peek($card['ticket'], $this->user)['data'];
        $this->assertSame(['id' => $this->order->id, 'status' => 'Aprobado'], $data, 'el cuerpo es solo el id y el estado');

        $before = ProductionOrder::find($this->order->id)->only(['technical_sheet_id', 'cut', 'production_place', 'supplier_id', 'priority']);

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');

        $fresh = ProductionOrder::find($this->order->id);
        $this->assertSame(ProductionOrder::APPROVED, $fresh->status);
        $this->assertEquals($before, $fresh->only(array_keys($before)));
        $this->assertSame('assistant', $fresh->audits()->latest('id')->first()->origin);
        $this->assertSame($card['done'], $message->fresh()->meta['action']['result']);
    }

    public function test_there_is_nothing_to_approve_in_a_lot_that_is_already_approved_or_cancelled(): void
    {
        $this->assertStringContainsString('no hay nada que aprobar', $this->failure(fn () => $this->approve()));

        $this->order->forceFill(['status' => ProductionOrder::CANCELLED])->save();
        $this->assertStringContainsString('no se reactiva', $this->failure(fn () => $this->approve()));
    }

    public function test_a_lot_whose_technical_sheet_is_pending_is_not_approved(): void
    {
        $this->pending();
        $this->sheet->forceFill(['status' => TechnicalSheet::PENDING])->save();

        $this->assertStringContainsString('su ficha técnica está Pendiente', $this->failure(fn () => $this->approve()));
    }

    public function test_a_lot_already_started_does_not_change_its_status(): void
    {
        $this->pending();
        $this->make('Movement', ['model_type' => Process::class, 'model_id' => $this->first->id, 'production_order_detail_id' => $this->curve->id]);

        $this->assertStringContainsString('ya se empezó a trabajar', $this->failure(fn () => $this->approve()));
    }

    public function test_if_someone_changed_the_status_before_confirming_the_approval_is_rejected_but_a_priority_change_is_not(): void
    {
        $this->pending();
        ['message' => $message, 'card' => $card] = $this->approve();

        $this->order->forceFill(['priority' => 5])->save();
        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->assertSame(ProductionOrder::APPROVED, $this->order->fresh()->status);

        $this->pending();
        ['message' => $second, 'card' => $second_card] = $this->approve();
        $this->setStatus(ProductionOrder::CANCELLED);

        $this->confirm($second, $second_card)->assertOk()->assertJsonPath('data.status', 'error');
        $this->assertSame(ProductionOrder::CANCELLED, $this->order->fresh()->status, 'no se pisó lo de la otra persona');
    }

    public function test_the_approval_needs_the_permission_and_the_ticket_is_single_use(): void
    {
        $without = $this->makeUser(['assistant.chat', 'assistant.chat.write', 'management.production.find']);
        $this->pending();

        $this->assertArrayNotHasKey('approve_lot', $this->actions()->enabledFor($without));
        $this->assertStringContainsString('no tiene permiso', $this->failure(fn () => $this->proposed('approve_lot', ['reference' => $this->reference], $without)));

        ['message' => $message, 'card' => $card] = $this->approve();
        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->setStatus(ProductionOrder::PENDING);
        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->assertSame(ProductionOrder::PENDING, $this->order->fresh()->status, 'el ticket no se ejecuta otra vez');
    }

    public function test_a_reference_without_a_cut_takes_its_only_open_lot_or_asks_which(): void
    {
        $code = substr($this->reference, 0, -2);
        $this->pending();

        $first = $this->approve(['reference' => $code]);
        $this->assertSame($this->reference, $first['card']['reference'], 'un solo lote: lo toma');
        $this->actions()->cancel($this->user, $first['message']->id, $first['card']['ticket']);

        $cancelled = $this->lot('B', ProductionOrder::CANCELLED);
        $second = $this->approve(['reference' => $code]);
        $this->assertSame($this->reference, $second['card']['reference'], 'los cancelados no cuentan');
        $this->actions()->cancel($this->user, $second['message']->id, $second['card']['ticket']);

        $this->lot('C', ProductionOrder::PENDING);
        $text = $this->failure(fn () => $this->approve(['reference' => $code]));
        $this->assertStringContainsString('tiene varios lotes: A (Pendiente), C (Pendiente)', $text);
        $this->assertStringContainsString('ask_clarification', $text);
        $this->assertStringNotContainsString('B (', $text);

        $this->order->forceFill(['status' => ProductionOrder::CANCELLED])->save();
        ProductionOrder::where('cut', 'C')->where('technical_sheet_id', $this->sheet->id)->update(['status' => ProductionOrder::CANCELLED]);
        $this->assertStringContainsString('Todos los lotes de '.$code.' están cancelados', $this->failure(fn () => $this->approve(['reference' => $code])));
        $this->assertNotNull($cancelled);
    }

    public function test_the_instructions_tell_blessi_how_to_approve(): void
    {
        $text = (new KanriAssistant($this->user))->instructions();

        $this->assertStringContainsString('propose_action con approve_lot, schedule_lot o unschedule_lot', $text);
        $this->assertStringContainsString('¿Lo apruebo y luego le pongo la fecha?', $text);
        $this->assertStringContainsString('son dos pasos, una tarjeta por mensaje', $text);
    }

    public function test_the_ticket_is_single_use(): void
    {
        ['message' => $message, 'card' => $card] = $this->schedule();

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');

        $this->assertSame(1, ProductionOrderDetail::where('production_order_id', $this->order->id)->where('model_type', Process::class)->count());
        $this->assertSame(1, $this->detail($this->first)->audits()->where('event', 'created')->count(), 'se ejecutó una sola vez');
    }

    public function test_another_person_cannot_use_the_ticket(): void
    {
        ['message' => $message, 'card' => $card] = $this->schedule();
        $other = $this->makeUser(['assistant.chat', 'assistant.chat.write', 'management.production.save']);

        $this->confirm($message, $card, $other)->assertStatus(422);
        $this->assertNull($this->detail($this->first));
    }

    public function test_a_lot_is_found_by_its_reference_or_by_its_id_and_the_process_without_assignment(): void
    {
        $this->assertEmpty($this->user->processes()->get(), 'la persona no tiene procesos asignados');

        $this->schedule(['reference' => strtolower($this->reference)]);
        $by_id = $this->proposed('schedule_lot', ['production_order_id' => $this->order->id, 'process' => 'ztest lote segundo', 'date' => self::DAY]);

        $this->assertSame($this->reference.' · ZTEST LOTE SEGUNDO', $by_id['card']['reference']);
        $this->assertStringContainsString('No encontré el lote', $this->failure(fn () => $this->proposed('schedule_lot', ['reference' => 'NOEXISTE-A', 'process' => $this->first->name, 'date' => self::DAY])));
        $this->assertStringContainsString('no es un proceso que se programe', $this->failure(fn () => $this->proposed('schedule_lot', ['reference' => $this->reference, 'process' => 'INVENTADO', 'date' => self::DAY])));
    }
}
