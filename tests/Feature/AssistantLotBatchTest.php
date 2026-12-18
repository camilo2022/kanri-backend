<?php

namespace Tests\Feature;

use App\Ai\Tools\ProposeAction;
use App\Mcp\McpFailure;
use App\Models\Permission;
use App\Models\Process;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;
use App\Models\User;
use App\Services\AssistantActionService;
use App\Services\AssistantChatService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Tools\Request as ToolRequest;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Varios lotes de una vez (etapa 2b): una tarjeta por lote sin tope, los que no se pueden preparar quedan en una lista con su motivo, lo que
 * no alcanza en el tiempo se guarda para «continúa», y un lote y proceso con tarjeta pendiente no recibe otra.
 */
class AssistantLotBatchTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private const DAY = '2037-06-20';

    private User $user;

    private string $conversation_id;

    private Process $first;

    private Process $second;

    private TechnicalSheet $sheet;

    private string $code;

    /** @var array<string, ProductionOrder> */
    private array $lots = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        Queue::fake();
        Carbon::setTestNow(Carbon::parse('2037-06-01 09:00:00'));

        $this->first = $this->process('ZTEST LISTA PRIMERO');
        $this->second = $this->process('ZTEST LISTA SEGUNDO');
        $this->second->before_processes()->sync([$this->first->id]);

        $product = $this->make('Product', ['code' => 'ZTLS'.random_int(100, 999), 'trademark_id' => $this->catalog('Trademark', 'ZTEST MARCA LS'), 'subcategory_id' => $this->catalog('Subcategory', 'ZTEST SUBCATEGORIA LS')]);
        $this->code = $product->code;
        $this->sheet = $this->make('TechnicalSheet', [
            'product_id' => $product->id,
            'collection_id' => $this->catalog('Collection', 'ZTEST COLECCION LS'),
            'garment_type_id' => $this->catalog('GarmentType', 'ZTEST TIPO PRENDA LS'),
            'wash_tone_id' => $this->catalog('WashTone', 'ZTEST TONO LS'),
            'boot_type_id' => $this->catalog('BootType', 'ZTEST BOTA LS'),
            'status' => TechnicalSheet::APPROVED,
        ]);

        foreach ([$this->first, $this->second] as $process) {
            $this->make('TechnicalSheetDetail', ['technical_sheet_id' => $this->sheet->id, 'model_type' => Process::class, 'model_id' => $process->id, 'status' => TechnicalSheetDetail::APPROVED]);
        }

        Permission::firstOrCreate(['name' => 'assistant.chat.write'], ['title' => 'ZTEST ESCRIBIR CON BLESS', 'description' => 'ZTEST']);
        $this->user = $this->makeUser(['assistant.chat', 'assistant.chat.write', 'management.production.save']);
        $this->actingAs($this->user, 'sanctum');
        $this->conversation_id = (new AssistantChatService)->startConversation($this->user, 'Programa los lotes');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function process(string $name): Process
    {
        return $this->make('Process', ['name' => $name, 'description' => 'ZTEST', 'settings' => [
            'subprocesses' => false, 'subprocess_flow' => 'sequence', 'in_technical_sheet' => true, 'in_production_order' => true, 'color' => null,
            'any_workstation' => false, 'reprocesses' => false, 'holding' => false,
        ]]);
    }

    private function lot(string $cut, string $status = ProductionOrder::APPROVED): ProductionOrder
    {
        $order = $this->make('ProductionOrder', [
            'uuid' => (string) Str::uuid(), 'technical_sheet_id' => $this->sheet->id, 'consecutive' => 'ZT'.random_int(1000000, 9999999), 'production_place' => 'BLESS',
            'efficiency' => 85, 'cut' => $cut, 'width' => 1.6, 'pocket_fabric' => false, 'observation' => 'ZTEST', 'priority' => 3, 'settings' => [], 'status' => $status,
        ]);
        $order->color()->sync([$this->catalog('Color', 'ZTEST COLOR LS '.$cut)]);

        return $this->lots[$cut] = $order;
    }

    /** Los lotes A… hasta la letra dada, todos aprobados. */
    private function lots(string $last): void
    {
        foreach (range('A', $last) as $cut) {
            $this->lot($cut);
        }
    }

    private function actions(): AssistantActionService
    {
        return app(AssistantActionService::class);
    }

    private function items(array $cuts, ?Process $process = null, string $date = self::DAY): array
    {
        return array_map(fn (string $cut) => ['reference' => $this->code.'-'.$cut, 'process' => ($process ?? $this->first)->name, 'date' => $date], $cuts);
    }

    /**
     * Un turno de Blessi: corre lo que se le pida y deja el mensaje con sus tarjetas, como lo hace RunAssistantTurn.
     *
     * @return array{message: ConversationMessage, cards: array<int, array<string, mixed>>, result: array<string, mixed>, attached: array<string, mixed>|null}
     */
    private function turn(callable $work): array
    {
        $run_id = (string) Str::uuid();
        $result = $work($run_id);

        $message = ConversationMessage::query()->create([
            'id' => (string) Str::orderedUuid(),
            'conversation_id' => $this->conversation_id,
            'participant_type' => 'user',
            'participant_id' => $this->user->id,
            'agent' => 'KanriAssistant',
            'role' => 'assistant',
            'content' => 'Revisa las tarjetas.',
            'attachments' => [],
            'steps' => [['content' => 'Revisa las tarjetas.', 'tool_calls' => [], 'reasoning' => '', 'replay_blocks' => []]],
            'usage' => [],
            'meta' => [],
            'status' => 'completed',
        ]);
        $attached = $this->actions()->attach($run_id, $this->conversation_id);

        return ['message' => $message->refresh(), 'cards' => $attached['actions'] ?? [], 'result' => $result, 'attached' => $attached];
    }

    private function many(string $action, array $items): array
    {
        return $this->turn(fn (string $run_id) => $this->actions()->proposeMany($this->user, $run_id, $this->conversation_id, $action, $items));
    }

    private function confirm(ConversationMessage $message, array $card)
    {
        $route = Route::getRoutes()->getByAction('App\\Http\\Controllers\\AssistantChatController@confirm');

        return $this->actingAs($this->user, 'sanctum')->postJson('/'.str_replace('{message_id}', $message->id, $route->uri()), ['ticket' => $card['ticket']]);
    }

    private function dateOf(ProductionOrder $order, Process $process): ?string
    {
        return ProductionOrderDetail::where('production_order_id', $order->id)->where('model_type', Process::class)->where('model_id', $process->id)->first()?->settings->date;
    }

    public function test_many_lots_make_one_card_each_with_no_limit(): void
    {
        $this->lots('Z');

        $turn = $this->many('schedule_lot', $this->items(range('A', 'Z')));

        $this->assertSame(26, $turn['result']['prepared']);
        $this->assertSame(0, $turn['result']['remaining']);
        $this->assertCount(26, $turn['cards'], 'más de 5 y más de 25: sin tope');
        $this->assertCount(26, array_unique(array_column($turn['cards'], 'ticket')));
        $this->assertSame($turn['cards'][0], $turn['attached']['action'], 'la primera tarjeta sigue en action');
        $this->assertCount(26, $turn['message']->meta['actions']);
        $this->assertSame('lot_schedule', $turn['cards'][5]['kind']);
        $this->assertSame($this->code.'-A · ZTEST LISTA PRIMERO', $turn['cards'][0]['reference']);
        $this->assertSame(['reference' => $this->code, 'cut' => 'A', 'process' => 'ZTEST LISTA PRIMERO'], $turn['cards'][0]['lot']);
        $this->assertSame(0, ProductionOrderDetail::where('model_type', Process::class)->where('model_id', $this->first->id)->count(), 'proponer no guarda nada');
    }

    public function test_the_lots_that_cannot_be_prepared_are_listed_with_their_reason(): void
    {
        $this->lots('C');
        $this->lot('D', ProductionOrder::CANCELLED);
        $this->lot('E', ProductionOrder::PENDING);

        $items = [...$this->items(['A', 'B', 'D', 'E']), ['reference' => 'NOEXISTE-A', 'process' => $this->first->name, 'date' => self::DAY], ['reference' => $this->code.'-C', 'process' => $this->first->name, 'date' => '2037-05-30']];
        $turn = $this->many('schedule_lot', $items);

        $this->assertSame(2, $turn['result']['prepared']);
        $this->assertCount(4, $turn['result']['failures']);

        $reasons = collect($turn['result']['failures'])->keyBy('reference');
        $this->assertStringContainsString('está cancelado', $reasons[$this->code.'-D']['reason']);
        $this->assertStringContainsString('primero hay que aprobarlo', $reasons[$this->code.'-E']['reason']);
        $this->assertStringContainsString('No encontré el lote', $reasons['NOEXISTE-A']['reason']);
        $this->assertStringContainsString('La fecha ya pasó', $reasons[$this->code.'-C']['reason']);
        $this->assertSame($this->first->name, $reasons[$this->code.'-D']['process']);

        foreach ($reasons as $failure) {
            $this->assertStringNotContainsString('Díselo', $failure['reason'], 'el motivo es para la persona, no instrucciones para Blessi');
            $this->assertStringNotContainsString('Ofrécele', $failure['reason']);
        }

        $this->assertSame($turn['result']['failures'], $turn['message']->meta['action_failures'], 'las fallas quedan en el mensaje para mostrarse en una tabla');
    }

    public function test_a_lot_and_process_with_a_pending_card_never_get_another(): void
    {
        $this->lots('B');

        $turn = $this->many('schedule_lot', [...$this->items(['A']), ...$this->items(['A']), ...$this->items(['B'])]);

        $this->assertSame(2, $turn['result']['prepared'], 'el duplicado del mismo envío no hace otra tarjeta');
        $this->assertCount(1, $turn['result']['failures']);
        $this->assertStringContainsString('Ya hay una tarjeta pendiente', $turn['result']['failures'][0]['reason']);

        $again = $this->many('schedule_lot', $this->items(['A', 'B']));
        $this->assertSame(0, $again['result']['prepared'], 'tampoco en otro mensaje mientras la anterior espera');
        $this->assertCount(2, $again['result']['failures']);

        $this->actions()->cancel($this->user, $turn['message']->id, $turn['cards'][0]['ticket']);
        $this->assertSame(1, $this->many('schedule_lot', $this->items(['A']))['result']['prepared'], 'cancelada la anterior, se puede pedir de nuevo');
    }

    public function test_continue_prepares_exactly_the_saved_items_without_repeating_or_skipping(): void
    {
        $this->lots('F');
        config(['assistant_chat.write.batch_seconds' => 0]);

        $first = $this->many('schedule_lot', $this->items(['A', 'B', 'C', 'D', 'E', 'F']));

        $this->assertSame(0, $first['result']['prepared']);
        $this->assertSame(6, $first['result']['remaining']);
        $this->assertSame(6, $first['attached']['pending']);
        $this->assertSame('schedule_lot', $first['message']->meta['pending_items']['action']);
        $this->assertSame($this->items(['A', 'B', 'C', 'D', 'E', 'F']), $first['message']->meta['pending_items']['items']);

        config(['assistant_chat.write.batch_seconds' => 70]);
        $turn = $this->turn(fn (string $run_id) => $this->actions()->continuePending($this->user, $run_id, $this->conversation_id));

        $this->assertSame(6, $turn['result']['prepared']);
        $this->assertSame(0, $turn['result']['remaining']);
        $this->assertSame(array_map(fn ($cut) => $this->code.'-'.$cut.' · ZTEST LISTA PRIMERO', ['A', 'B', 'C', 'D', 'E', 'F']), array_column($turn['cards'], 'reference'), 'cada lote una vez y en orden');
        $this->assertArrayNotHasKey('pending_items', $first['message']->fresh()->meta, 'lo procesado ya no está pendiente en el mensaje anterior');
        $this->assertArrayNotHasKey('pending_items', $turn['message']->meta);

        $this->assertStringContainsString('No hay lotes pendientes', $this->failure(fn () => $this->turn(fn (string $run_id) => $this->actions()->continuePending($this->user, $run_id, $this->conversation_id))));
    }

    public function test_the_same_lot_in_two_following_processes_is_checked_again_when_each_card_is_confirmed(): void
    {
        $this->lots('A');

        $turn = $this->many('schedule_lot', [
            ['reference' => $this->code.'-A', 'process' => $this->first->name, 'date' => '2037-06-22'],
            ['reference' => $this->code.'-A', 'process' => $this->second->name, 'date' => '2037-06-21'],
        ]);

        $this->assertCount(2, $turn['cards'], 'cada tarjeta es válida por sí sola al proponerse');

        $this->confirm($turn['message'], $turn['cards'][0])->assertOk()->assertJsonPath('data.status', 'confirmed');
        $second = $this->confirm($turn['message'], $turn['cards'][1])->assertOk();

        $this->assertSame('error', $second->json('data.status'));
        $this->assertStringContainsString('no puede ser anterior a la fecha de programación del proceso '.$this->first->name, $second->json('data.result'));
        $this->assertSame('2037-06-22', $this->dateOf($this->lots['A'], $this->first));
        $this->assertNull($this->dateOf($this->lots['A'], $this->second));
    }

    public function test_confirming_one_card_does_not_touch_the_others_and_a_failing_one_does_not_stop_the_rest(): void
    {
        $this->lots('D');
        $turn = $this->many('schedule_lot', $this->items(['A', 'B', 'C', 'D']));

        $this->lots['B']->forceFill(['status' => ProductionOrder::CANCELLED])->save();
        $results = [];

        foreach ($turn['cards'] as $card) {
            $results[] = $this->confirm($turn['message'], $card)->assertOk()->json('data.status');
        }

        $this->assertSame(['confirmed', 'error', 'confirmed', 'confirmed'], $results, 'la que falla no frena a las demás');
        $this->assertSame(self::DAY, $this->dateOf($this->lots['A'], $this->first));
        $this->assertNull($this->dateOf($this->lots['B'], $this->first));

        $stored = collect($turn['message']->fresh()->meta['actions'])->pluck('status')->all();
        $this->assertSame(['confirmed', 'error', 'confirmed', 'confirmed'], $stored);
        $this->assertSame('confirmed', $turn['message']->fresh()->meta['action']['status'], 'action refleja la primera tarjeta');
    }

    public function test_an_expired_card_is_shown_expired_and_is_not_executed(): void
    {
        $this->lots('B');
        $turn = $this->many('schedule_lot', $this->items(['A', 'B']));

        Carbon::setTestNow(Carbon::parse('2037-06-01 10:00:00'));

        $response = $this->confirm($turn['message'], $turn['cards'][0])->assertOk();
        $this->assertSame('expired', $response->json('data.status'));
        $this->assertNull($this->dateOf($this->lots['A'], $this->first));

        $route = Route::getRoutes()->getByAction('App\\Http\\Controllers\\AssistantChatController@conversation');
        $conversation = $this->getJson('/'.str_replace('{id}', $this->conversation_id, $route->uri()))->assertOk()->json('data.messages');
        $shown = collect($conversation)->firstWhere('id', $turn['message']->id);

        $this->assertSame(['expired', 'expired'], array_column($shown['actions'], 'status'));
        $this->assertSame('expired', $shown['action']['status']);
        $this->assertStringContainsString('Pídemelo de nuevo', $shown['actions'][1]['result']);
    }

    public function test_the_conversation_returns_the_list_the_first_card_and_the_failures(): void
    {
        $this->lots('B');
        $turn = $this->many('schedule_lot', [...$this->items(['A', 'B']), ['reference' => 'NOEXISTE-A', 'process' => $this->first->name, 'date' => self::DAY]]);

        $route = Route::getRoutes()->getByAction('App\\Http\\Controllers\\AssistantChatController@conversation');
        $shown = collect($this->getJson('/'.str_replace('{id}', $this->conversation_id, $route->uri()))->assertOk()->json('data.messages'))->firstWhere('id', $turn['message']->id);

        $this->assertCount(2, $shown['actions']);
        $this->assertSame($shown['actions'][0]['ticket'], $shown['action']['ticket']);
        $this->assertCount(1, $shown['action_failures']);
        $this->assertSame('NOEXISTE-A', $shown['action_failures'][0]['reference']);
        $this->assertArrayNotHasKey('history_line', $shown['actions'][0]);
    }

    public function test_the_lists_of_one_response_are_of_the_same_action_and_transfers_and_shifts_stay_one_card(): void
    {
        $this->lots('B');
        $run = (string) Str::uuid();

        $this->actions()->proposeMany($this->user, $run, $this->conversation_id, 'schedule_lot', $this->items(['A']));
        $text = $this->failure(fn () => $this->actions()->proposeMany($this->user, $run, $this->conversation_id, 'approve_lot', [['reference' => $this->code.'-B']]));
        $this->assertStringContainsString('de la misma acción', $text);

        $this->assertStringContainsString('van de a uno por mensaje', $this->failure(fn () => $this->actions()->proposeMany($this->user, (string) Str::uuid(), $this->conversation_id, 'create_shift', [['process' => $this->first->name]])));
    }

    public function test_a_list_asks_for_the_permission_and_a_mixed_item_never_reaches_the_card(): void
    {
        $without = $this->makeUser(['assistant.chat', 'assistant.chat.write', 'management.production.find']);
        $this->lots('A');

        $text = $this->failure(fn () => $this->actions()->proposeMany($without, (string) Str::uuid(), $this->conversation_id, 'schedule_lot', $this->items(['A'])));
        $this->assertStringContainsString('no tiene permiso', $text);

        $this->assertStringContainsString('No mandaste ningún lote', $this->failure(fn () => $this->actions()->proposeMany($this->user, (string) Str::uuid(), $this->conversation_id, 'schedule_lot', [])));
    }

    public function test_the_tool_prepares_the_list_and_tells_blessi_not_to_repeat_the_failures(): void
    {
        $this->lots('B');
        $tool = new ProposeAction($this->user, (string) Str::uuid(), $this->conversation_id);

        $answer = json_decode((string) $tool->handle(new ToolRequest([
            'action' => 'schedule_lot',
            'items' => [...$this->items(['A', 'B']), ['reference' => 'NOEXISTE-A', 'process' => $this->first->name, 'date' => self::DAY]],
        ])), true);

        $this->assertTrue($answer['ok']);
        $this->assertSame(2, $answer['tarjetas_preparadas']);
        $this->assertSame(1, $answer['lotes_que_no_se_pudieron_preparar']);
        $this->assertSame(0, $answer['lotes_por_preparar']);
        $this->assertStringContainsString('NO los repitas ni los listes', $answer['message']);
        $this->assertStringContainsString('confirmar todas', $answer['message']);
        $this->assertArrayNotHasKey('failures', $answer, 'las fallas no viajan a Claude: se muestran en la tabla');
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
}
