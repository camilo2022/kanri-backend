<?php

namespace Tests\Feature;

use App\Assistant\Agents\KanriAssistant;
use App\Assistant\Tools\Write\ProposeAction;
use App\Mcp\McpFailure;
use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductionOrderDetail;
use App\Models\User;
use App\Services\AssistantActionService;
use App\Services\AssistantChatService;
use App\Support\CompletedConversationStore;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Tools\Request as ToolRequest;
use Tests\Support\MakesPeople;
use Tests\Support\MakesTransfers;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Acciones de escritura de Blessi (etapa 1: aprobar y rechazar traslado): lista blanca, ticket propio, tarjeta, confirmación con los
 * permisos de la persona y resultado anotado en el historial sin dos mensajes de Blessi seguidos.
 */
class AssistantActionTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesTransfers, MakesUsers;

    private const SONNET = 'claude-sonnet-5-5';

    private const HAIKU = 'claude-haiku-5-5';

    private User $user;

    private string $conversation_id;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->makeTransfer();

        Permission::firstOrCreate(['name' => 'assistant.chat.write'], ['title' => 'ZTEST ESCRIBIR CON BLESSI', 'description' => 'ZTEST']);
        $this->user = $this->makeUser(['movements.approve', 'movements.decline', 'assistant.chat', 'assistant.chat.write']);
        $this->user->processes()->sync([$this->destination_process->id]);
        $this->actingAs($this->user, 'sanctum');

        $this->conversation_id = (new AssistantChatService)->startConversation($this->user, 'Aprueba el traslado');
    }

    private function actions(): AssistantActionService
    {
        return app(AssistantActionService::class);
    }

    /**
     * Blessi propone y el turno termina: la tarjeta queda en el mensaje final de Blessi.
     *
     * @return array{message: ConversationMessage, card: array<string, mixed>}
     */
    private function proposed(string $action = 'approve_transfer', array $data = [], ?User $user = null, bool $show_curve = false): array
    {
        $user ??= $this->user;
        $run_id = (string) Str::uuid();

        $this->actions()->propose($user, $run_id, $this->conversation_id, $action, $data + ['movement_detail_id' => $this->transfer->id], $show_curve);

        $message = $this->assistantMessage('Revisa la tarjeta.');
        $attached = $this->actions()->attach($run_id, $this->conversation_id);

        return ['message' => $message->refresh(), 'card' => $attached['action']];
    }

    private function assistantMessage(string $content): ConversationMessage
    {
        return ConversationMessage::query()->create([
            'id' => (string) Str::orderedUuid(),
            'conversation_id' => $this->conversation_id,
            'participant_type' => 'user',
            'participant_id' => $this->user->id,
            'agent' => 'KanriAssistant',
            'role' => 'assistant',
            'content' => $content,
            'attachments' => [],
            'steps' => [['content' => $content, 'tool_calls' => [], 'reasoning' => '', 'replay_blocks' => []]],
            'usage' => [],
            'meta' => [],
            'status' => 'completed',
        ]);
    }

    private function confirm(ConversationMessage $message, array $card, array $body = [], ?User $as = null)
    {
        $route = Route::getRoutes()->getByAction('App\\Http\\Controllers\\AssistantChatController@confirm');

        return $this->actingAs($as ?? $this->user, 'sanctum')->postJson('/'.str_replace('{message_id}', $message->id, $route->uri()), ['ticket' => $card['ticket']] + $body);
    }

    private function cancel(ConversationMessage $message, array $card)
    {
        $route = Route::getRoutes()->getByAction('App\\Http\\Controllers\\AssistantChatController@cancel');

        return $this->postJson('/'.str_replace('{message_id}', $message->id, $route->uri()), ['ticket' => $card['ticket']]);
    }

    private function accepted(): array
    {
        return $this->transfer->movement_detail_quantities()->orderBy('size_id')->pluck('quantity', 'size_id')->map(fn ($quantity) => (int) $quantity)->all();
    }

    public function test_actions_are_offered_with_permission_to_any_model_and_never_with_attachments(): void
    {
        $this->assertTrue($this->actions()->available($this->user, false));
        $this->assertFalse($this->actions()->available($this->user, true));
        $this->assertFalse($this->actions()->available($this->makeUser(['assistant.chat']), false));

        $names = fn (User $user, string $model, bool $files) => collect((new KanriAssistant($user, $model, $files, $this->conversation_id, 'run'))->tools())->map(fn ($tool) => $tool->name())->all();

        $this->assertContains('propose_action', $names($this->user, self::SONNET, false));
        $this->assertContains('propose_action', $names($this->user, self::HAIKU, false));
        $this->assertNotContains('propose_action', $names($this->user, self::SONNET, true));
        $this->assertNotContains('propose_action', $names($this->makeUser(['assistant.chat']), self::HAIKU, false));
    }

    public function test_only_the_whitelisted_and_enabled_actions_can_be_proposed(): void
    {
        $this->assertSame(['approve_transfer', 'decline_transfer', 'cancel_transfer', 'send_transfer', 'create_shift', 'update_shift', 'delete_shift', 'schedule_lot', 'unschedule_lot', 'approve_lot'], array_keys($this->actions()->enabled()));

        $this->expectException(McpFailure::class);
        $this->actions()->propose($this->user, 'run', $this->conversation_id, 'schedule_lots', ['movement_detail_id' => $this->transfer->id]);
    }

    public function test_the_card_is_built_by_kanri_with_the_real_data(): void
    {
        ['card' => $card] = $this->proposed('approve_transfer', ['quantities' => [['size_id' => $this->sizes[1]->id, 'quantity' => 7]]]);

        $this->assertSame('pending', $card['status']);
        $this->assertSame('Aprobar traslado', $card['title']);
        $this->assertStringStartsWith('ZTTR', $card['reference']);
        $this->assertStringEndsWith('-A', $card['reference']);
        $this->assertSame('ZTEST PROCESO ORIGEN', $card['from']);
        $this->assertSame('ZTEST PROCESO DESTINO', $card['to']);
        $this->assertSame([[10, 7], [20, 20], [5, 5]], collect($card['sizes'])->map(fn ($size) => [$size['sent'], $size['accepted']])->all());
    }

    public function test_the_summary_comes_from_the_ticket_quantities_and_never_from_the_text_of_blessi(): void
    {
        $name = fn (int $position) => $this->sizes[$position]->name;

        $this->assertSame(['Todas las tallas completas (35)'], $this->proposed()['card']['summary']);

        $this->assertSame(
            ['Aceptas 32 de 35', 'Talla '.$name(1).': 7 de 10'],
            $this->proposed('approve_transfer', ['quantities' => [['size_id' => $this->sizes[1]->id, 'quantity' => 7], ['size_id' => $this->sizes[2]->id, 'quantity' => 20]]])['card']['summary']
        );

        $this->assertSame(['Rechazas el traslado completo (35 unidades)'], $this->proposed('decline_transfer', ['observation' => 'NO ES LO PEDIDO'])['card']['summary']);

        // El texto de Blessi puede decir cualquier cosa: el resumen guardado en el mensaje sale de las cantidades del ticket
        $run_id = (string) Str::uuid();
        $this->actions()->propose($this->user, $run_id, $this->conversation_id, 'approve_transfer', ['movement_detail_id' => $this->transfer->id, 'quantities' => [['size_id' => $this->sizes[3]->id, 'quantity' => 0]]]);
        $message = $this->assistantMessage('Aceptas 999 de 999: todo completo.');
        $this->actions()->attach($run_id, $this->conversation_id);

        $this->assertSame(['Aceptas 30 de 35', 'Talla '.$name(3).': 0 de 5'], $message->refresh()->meta['action']['summary']);
    }

    public function test_the_compact_card_hides_the_curve_and_confirms_exactly_what_was_proposed(): void
    {
        ['message' => $message, 'card' => $card] = $this->proposed('approve_transfer', ['quantities' => [['size_id' => $this->sizes[1]->id, 'quantity' => 7]]]);

        $this->assertFalse($card['show_curve']);
        $this->assertContains('observation', $card['editable']);

        // Lo que llegue de fuera en cantidades se ignora: se confirma lo que Kanri guardó en el ticket
        $this->confirm($message, $card, ['quantities' => [['size_id' => $this->sizes[1]->id, 'quantity' => 0], ['size_id' => $this->sizes[2]->id, 'quantity' => 0], ['size_id' => $this->sizes[3]->id, 'quantity' => 0]]])->assertOk();

        $this->assertSame([$this->sizes[1]->id => 7, $this->sizes[2]->id => 20, $this->sizes[3]->id => 5], $this->accepted());
    }

    public function test_the_curve_is_editable_only_when_it_was_asked_for(): void
    {
        ['card' => $card] = $this->proposed('approve_transfer', [], null, true);

        $this->assertTrue($card['show_curve']);
        $this->assertContains('quantities', $card['editable']);
        $this->assertContains('observation', $card['editable']);
    }

    public function test_an_invalid_proposal_never_makes_a_card(): void
    {
        $this->expectException(McpFailure::class);

        try {
            $this->actions()->propose($this->makeUser(['assistant.chat', 'assistant.chat.write']), 'run', $this->conversation_id, 'approve_transfer', ['movement_detail_id' => $this->transfer->id]);
        } finally {
            $this->assertNull($this->actions()->registered('run'));
        }
    }

    public function test_only_one_action_per_turn(): void
    {
        $this->actions()->propose($this->user, 'run-uno', $this->conversation_id, 'approve_transfer', ['movement_detail_id' => $this->transfer->id]);

        $this->expectException(McpFailure::class);
        $this->actions()->propose($this->user, 'run-uno', $this->conversation_id, 'decline_transfer', ['movement_detail_id' => $this->transfer->id]);
    }

    public function test_confirming_approves_the_transfer_with_the_assistant_origin_in_the_audit(): void
    {
        ['message' => $message, 'card' => $card] = $this->proposed();

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');

        $this->assertSame(MovementDetail::APPROVED, $this->transfer->fresh()->status);
        $this->assertSame('confirmed', $message->fresh()->meta['action']['status']);
        $this->assertSame(35, $message->fresh()->meta['action']['units'], 'la tarjeta resuelta guarda las unidades del traslado');
        $audit = $this->transfer->audits()->latest('id')->first();

        $this->assertSame('assistant', $audit->origin);
        $this->assertSame($this->user->getMorphClass(), $audit->user_type);
        $this->assertSame($this->user->id, $audit->user_id);
    }

    public function test_the_person_can_lower_the_accepted_quantities_but_never_above_what_was_sent(): void
    {
        ['message' => $message, 'card' => $card] = $this->proposed('approve_transfer', [], null, true);

        $this->confirm($message, $card, ['quantities' => [['size_id' => $this->sizes[1]->id, 'quantity' => 11]]])->assertStatus(422)->assertJsonValidationErrors(['quantities']);
        $this->assertSame(MovementDetail::PENDING, $this->transfer->fresh()->status);

        $this->confirm($message, $card, ['quantities' => [['size_id' => $this->sizes[1]->id, 'quantity' => 6], ['size_id' => $this->sizes[2]->id, 'quantity' => 20], ['size_id' => $this->sizes[3]->id, 'quantity' => 0]]])->assertOk();

        $this->assertSame([$this->sizes[1]->id => 6, $this->sizes[2]->id => 20, $this->sizes[3]->id => 0], $this->accepted());
    }

    public function test_declining_needs_the_reason_and_never_invents_it(): void
    {
        ['message' => $message, 'card' => $card] = $this->proposed('decline_transfer');

        $this->assertTrue($card['observation_required']);
        $this->assertNull($card['observation']);

        $this->confirm($message, $card)->assertStatus(422)->assertJsonValidationErrors(['observation']);
        $this->confirm($message, $card, ['observation' => '   '])->assertStatus(422)->assertJsonValidationErrors(['observation']);
        $this->assertSame(MovementDetail::PENDING, $this->transfer->fresh()->status);

        $this->confirm($message, $card, ['observation' => 'NO COINCIDE LA CANTIDAD'])->assertOk()->assertJsonPath('data.status', 'confirmed');

        $this->assertSame([MovementDetail::DECLINED, 'NO COINCIDE LA CANTIDAD'], [$this->transfer->fresh()->status, $this->transfer->fresh()->observation]);
    }

    /**
     * La persona de la conversación pasa a ser quien envió el traslado: tiene asignado el proceso de origen y, si se pide, puede cancelar.
     */
    private function sender(bool $can_cancel = true): User
    {
        $this->user->processes()->sync([$this->origin_process->id]);

        if ($can_cancel) {
            $this->user->givePermissionTo('movements.cancel');
        }

        return $this->user;
    }

    public function test_cancelling_a_transfer_is_done_by_the_sending_process_with_the_reason_and_the_assistant_origin(): void
    {
        $this->sender();
        ['message' => $message, 'card' => $card] = $this->proposed('cancel_transfer');

        $this->assertSame('cancel', $card['kind']);
        $this->assertSame($this->origin_process->name, $card['from']);
        $this->assertSame($this->destination_process->name, $card['to']);
        $this->assertTrue($card['observation_required']);
        $this->assertSame(['Cancelas el traslado completo (35 unidades)'], $card['summary']);

        $this->confirm($message, $card)->assertStatus(422)->assertJsonValidationErrors(['observation']);
        $this->assertSame(MovementDetail::PENDING, $this->transfer->fresh()->status);

        $this->confirm($message, $card, ['observation' => 'ME EQUIVOQUE DE LOTE'])->assertOk()->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.units', 35);

        $this->assertSame(MovementDetail::CANCELLED, $this->transfer->fresh()->status);
        $audit = $this->transfer->audits()->latest('id')->first();
        $this->assertSame('assistant', $audit->origin);
        $this->assertSame($this->user->id, $audit->user_id);
    }

    public function test_the_receiving_process_cannot_cancel_a_transfer(): void
    {
        $this->user->givePermissionTo('movements.cancel');

        $this->expectException(McpFailure::class);
        $this->proposed('cancel_transfer');
    }

    public function test_cancelling_needs_the_route_permission_and_a_pending_transfer(): void
    {
        $this->sender(false);

        try {
            $this->proposed('cancel_transfer');
            $this->fail('Sin movements.cancel no hay tarjeta');
        } catch (McpFailure) {
            $this->assertTrue(true);
        }

        $this->user->givePermissionTo('movements.cancel');
        MovementDetail::whereKey($this->transfer->id)->update(['status' => MovementDetail::APPROVED]);

        $this->expectException(McpFailure::class);
        $this->proposed('cancel_transfer');
    }

    public function test_the_cancel_ticket_cannot_be_used_twice(): void
    {
        $this->sender();
        ['message' => $message, 'card' => $card] = $this->proposed('cancel_transfer', ['observation' => 'POR ERROR']);

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');

        $this->assertSame(1, $this->transfer->audits()->where('event', 'updated')->count());
    }

    /**
     * Quien envía: tiene asignado el proceso de origen y el permiso de guardar traslados. El origen recibió 30, 40 y 10 aprobadas y ya
     * tiene 10, 20 y 5 pendientes por aceptar, así que puede enviar 20, 20 y 5.
     */
    private function stocked(): int
    {
        $this->user->processes()->sync([$this->origin_process->id]);
        $this->user->givePermissionTo('movements.save');

        $origin_id = (int) $this->transfer->model_id;
        $entry = $this->make('MovementDetail', ['movement_id' => $origin_id, 'model_type' => Movement::class, 'model_id' => $this->transfer->movement_id, 'status' => MovementDetail::APPROVED]);

        foreach ([[1, 30], [2, 40], [3, 10]] as [$n, $quantity]) {
            $this->make('MovementDetailQuantity', ['movement_detail_id' => $entry->id, 'size_id' => $this->sizes[$n]->id, 'quantity' => $quantity]);
        }

        return $origin_id;
    }

    private function sendData(int $origin_id, array $extra = []): array
    {
        return $extra + ['movement_id' => $origin_id, 'destination_process_id' => $this->destination_process->id];
    }

    private function sent(): ?MovementDetail
    {
        return MovementDetail::query()->where('model_type', Movement::class)->where('model_id', $this->transfer->model_id)->where('id', '!=', $this->transfer->id)->latest('id')->first();
    }

    public function test_sending_proposes_everything_available_when_there_are_no_quantities_and_never_more(): void
    {
        $origin_id = $this->stocked();
        ['card' => $card] = $this->proposed('send_transfer', $this->sendData($origin_id));

        $this->assertSame('send', $card['kind']);
        $this->assertSame($this->origin_process->name, $card['from']);
        $this->assertSame($this->destination_process->name, $card['to']);
        $this->assertFalse($card['show_curve']);
        $this->assertSame([[20, 20], [20, 20], [5, 5]], array_map(fn ($size) => [$size['sent'], $size['accepted']], $card['sizes']));
        $this->assertSame(['Talla ZTEST TALLA 1: 20 unidades', 'Talla ZTEST TALLA 2: 20 unidades', 'Talla ZTEST TALLA 3: 5 unidades', 'Total: 45 unidades'], $card['summary']);
        $this->assertSame([], $card['editable']);
        $this->assertNull($card['observation']);
    }

    public function test_sending_with_quantities_only_sends_those_sizes_and_confirming_creates_the_pending_transfer_with_the_assistant_origin(): void
    {
        $origin_id = $this->stocked();
        $quantities = [['size_id' => $this->sizes[2]->id, 'quantity' => 8]];
        ['message' => $message, 'card' => $card] = $this->proposed('send_transfer', $this->sendData($origin_id, ['quantities' => $quantities, 'only_listed' => true]));

        $this->assertSame(['Talla ZTEST TALLA 2: 8 unidades', 'Total: 8 unidades'], $card['summary']);

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.units', 8);

        $sent = $this->sent();
        $this->assertSame(MovementDetail::PENDING, $sent->status);
        $this->assertSame($this->destination_process->id, (int) $sent->movement->model_id);
        $this->assertSame([$this->sizes[2]->id => 8], $sent->movement_detail_quantities()->pluck('quantity', 'size_id')->map(fn ($quantity) => (int) $quantity)->all());
        $this->assertSame('assistant', $sent->audits()->latest('id')->first()->origin);
    }

    public function test_asking_for_more_than_is_available_in_a_size_makes_no_card_and_tells_how_to_ask_with_two_faces(): void
    {
        $origin_id = $this->stocked();

        try {
            $this->proposed('send_transfer', $this->sendData($origin_id, ['quantities' => [['size_id' => $this->sizes[3]->id, 'quantity' => 8]]]));
            $this->fail('Más de lo disponible sin cubrir no debe tener tarjeta de envío');
        } catch (McpFailure $failure) {
            $message = $failure->payload['message'];

            $this->assertStringContainsString('solo hay 5', $message);
            $this->assertStringContainsString('faltan 3', $message);
            $this->assertStringContainsString('ask_clarification', $message);
            $this->assertStringContainsString('Enviar solo las 5', $message);
            $this->assertStringContainsString('Redistribuir unidades por tallas', $message);
            $this->assertStringContainsString('only_if', $message);
            $this->assertStringContainsString('talla ZTEST TALLA 1: hasta 20', $message);
        }
    }

    public function test_the_send_card_only_shows_how_it_ends_and_does_not_let_edit_quantities(): void
    {
        $origin_id = $this->stocked();
        ['message' => $message, 'card' => $card] = $this->proposed('send_transfer', $this->sendData($origin_id));

        $this->assertSame([], $card['editable']);
        $this->assertSame('Trasladar', $card['confirm_label']);

        $this->confirm($message, $card, ['quantities' => [['size_id' => $this->sizes[1]->id, 'quantity' => 1]]])->assertOk()->assertJsonPath('data.units', 45);
    }

    public function test_a_size_can_be_covered_by_another_one_with_leftovers_like_the_screen_does(): void
    {
        $origin_id = $this->stocked();
        $quantities = [['size_id' => $this->sizes[1]->id, 'quantity' => 10], ['size_id' => $this->sizes[3]->id, 'quantity' => 8]];
        $moves = [['from_size_id' => $this->sizes[1]->id, 'to_size_id' => $this->sizes[3]->id, 'quantity' => 3]];
        ['message' => $message, 'card' => $card] = $this->proposed('send_transfer', $this->sendData($origin_id, ['quantities' => $quantities, 'only_listed' => true, 'redistributions' => $moves]));

        $this->assertSame(['Talla ZTEST TALLA 1: 10 unidades', 'Talla ZTEST TALLA 3: 8 unidades', 'Total: 18 unidades'], $card['summary']);

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.units', 18);

        $sent = $this->sent();
        $this->assertSame([$this->sizes[1]->id => 10, $this->sizes[3]->id => 8], $sent->movement_detail_quantities()->pluck('quantity', 'size_id')->map(fn ($quantity) => (int) $quantity)->all());
        $this->assertSame([[$this->sizes[1]->id, $this->sizes[3]->id, 3]], $sent->movement_detail_redistributions()->get()->map(fn ($row) => [$row->output_size_id, $row->input_size_id, (int) $row->quantity])->all());
    }

    public function test_the_sizes_the_person_did_not_name_are_sent_complete_and_the_donor_sends_less(): void
    {
        $origin_id = $this->stocked();
        $quantities = [['size_id' => $this->sizes[3]->id, 'quantity' => 8]];
        $moves = [['from_size_id' => $this->sizes[1]->id, 'to_size_id' => $this->sizes[3]->id, 'quantity' => 3]];

        ['card' => $plain] = $this->proposed('send_transfer', $this->sendData($origin_id, ['quantities' => [['size_id' => $this->sizes[3]->id, 'quantity' => 4]]]));
        $this->assertSame([20, 20, 4], array_column($plain['sizes'], 'accepted'));
        $this->assertSame(['Talla ZTEST TALLA 1: 20 unidades', 'Talla ZTEST TALLA 2: 20 unidades', 'Talla ZTEST TALLA 3: 4 unidades', 'Total: 44 unidades'], $plain['summary']);

        ['message' => $message, 'card' => $card] = $this->proposed('send_transfer', $this->sendData($origin_id, ['quantities' => $quantities, 'redistributions' => $moves]));

        $this->assertSame([[20, 17], [20, 20], [5, 8]], array_map(fn ($size) => [$size['sent'], $size['accepted']], $card['sizes']));
        $this->assertSame(['Talla ZTEST TALLA 1: 17 unidades', 'Talla ZTEST TALLA 2: 20 unidades', 'Talla ZTEST TALLA 3: 8 unidades', 'Total: 45 unidades'], $card['summary']);

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.units', 45);
        $this->assertEquals([$this->sizes[1]->id => 17, $this->sizes[2]->id => 20, $this->sizes[3]->id => 8], $this->sent()->movement_detail_quantities()->pluck('quantity', 'size_id')->map(fn ($quantity) => (int) $quantity)->all());
    }

    public function test_a_wrong_redistribution_makes_no_card(): void
    {
        $origin_id = $this->stocked();
        $quantities = [['size_id' => $this->sizes[1]->id, 'quantity' => 10], ['size_id' => $this->sizes[3]->id, 'quantity' => 8]];

        foreach ([
            [['from_size_id' => $this->sizes[1]->id, 'to_size_id' => $this->sizes[3]->id, 'quantity' => 2]],
            [['from_size_id' => $this->sizes[1]->id, 'to_size_id' => $this->sizes[3]->id, 'quantity' => 4]],
            [['from_size_id' => $this->sizes[1]->id, 'to_size_id' => $this->sizes[1]->id, 'quantity' => 3]],
            [['from_size_id' => $this->sizes[3]->id, 'to_size_id' => $this->sizes[2]->id, 'quantity' => 3]],
        ] as $moves) {
            try {
                $this->proposed('send_transfer', $this->sendData($origin_id, ['quantities' => $quantities, 'redistributions' => $moves]));
                $this->fail('Una redistribución que no cuadra no debe tener tarjeta');
            } catch (McpFailure) {
                $this->assertNull($this->sent());
            }
        }
    }

    public function test_when_no_other_size_can_give_it_says_so(): void
    {
        $origin_id = $this->stocked();

        try {
            $this->proposed('send_transfer', $this->sendData($origin_id, ['quantities' => [
                ['size_id' => $this->sizes[1]->id, 'quantity' => 20],
                ['size_id' => $this->sizes[2]->id, 'quantity' => 20],
                ['size_id' => $this->sizes[3]->id, 'quantity' => 6],
            ]]));
            $this->fail('Sin otra talla que dé no debe haber tarjeta');
        } catch (McpFailure $failure) {
            $this->assertStringContainsString('Ninguna otra talla puede darlas', $failure->payload['message']);
        }
    }

    private function otherReference(string $destination = 'MEDELLIN'): ProductionOrderDetail
    {
        return $this->make('ProductionOrderDetail', ['production_order_id' => $this->curve->production_order_id, 'model_type' => Product::class, 'model_id' => $this->curve->model_id, 'destination' => $destination]);
    }

    public function test_the_reference_the_person_says_is_found_by_kanri_without_ids_and_the_same_process_is_used(): void
    {
        $origin_id = $this->stocked();
        $target = $this->otherReference();
        $code = $this->curve->model->code.'-A';

        ['card' => $card] = $this->proposed('send_transfer', ['movement_id' => $origin_id, 'destination_reference' => $code, 'destination_process_id' => $this->origin_process->id]);

        $this->assertSame($code.' · MEDELLIN', $card['target']);
        $this->assertSame($this->origin_process->name, $card['to']);

        ['card' => $by_destination] = $this->proposed('send_transfer', ['movement_id' => $origin_id, 'destination_reference' => $code, 'destination_destination' => 'MEDELLIN']);
        $this->assertSame($code.' · MEDELLIN', $by_destination['target']);
        $this->assertNotNull($target->id);
    }

    public function test_a_reference_with_several_destinations_asks_which_and_an_unknown_one_says_so(): void
    {
        $origin_id = $this->stocked();
        $code = $this->curve->model->code.'-A';
        $this->otherReference('MEDELLIN');
        $this->otherReference('STARA');

        try {
            $this->proposed('send_transfer', ['movement_id' => $origin_id, 'destination_reference' => $code]);
            $this->fail('Con varios destinos y sin decir cuál no debe haber tarjeta');
        } catch (McpFailure $failure) {
            $this->assertStringContainsString('MEDELLIN, STARA', $failure->payload['message']);
            $this->assertStringContainsString('ask_clarification', $failure->payload['message']);
        }

        ['card' => $card] = $this->proposed('send_transfer', ['movement_id' => $origin_id, 'destination_reference' => $code, 'destination_destination' => 'STARA']);
        $this->assertSame($code.' · STARA', $card['target']);

        try {
            $this->proposed('send_transfer', ['movement_id' => $origin_id, 'destination_reference' => 'NOEXISTE9-A']);
            $this->fail('Una referencia que no existe no debe tener tarjeta');
        } catch (McpFailure $failure) {
            $this->assertStringContainsString('No encontré la referencia', $failure->payload['message']);
        }
    }

    public function test_without_saying_the_destination_it_goes_to_the_same_destination_when_there_is_one(): void
    {
        $origin_id = $this->stocked();
        $order = $this->curve->production_order;
        $other_order = $this->make('ProductionOrder', [
            'uuid' => (string) Str::uuid(),
            'technical_sheet_id' => $order->technical_sheet_id,
            'consecutive' => 'ZT0000022',
            'production_place' => 'BLESS',
            'efficiency' => 85,
            'cut' => 'B',
            'width' => 1.6,
            'pocket_fabric' => false,
            'settings' => [['large' => '4.66', 'quantity' => '8']],
            'status' => $order->status,
        ]);

        foreach (['MEDELLIN', 'NACIONAL'] as $destination) {
            $this->make('ProductionOrderDetail', ['production_order_id' => $other_order->id, 'model_type' => Product::class, 'model_id' => $this->curve->model_id, 'destination' => $destination]);
        }

        ['card' => $card] = $this->proposed('send_transfer', ['movement_id' => $origin_id, 'destination_reference' => $this->curve->model->code.'-B']);

        $this->assertSame($this->curve->model->code.'-B · NACIONAL', $card['target']);
    }

    public function test_the_same_process_without_another_reference_explains_that_another_reference_is_possible(): void
    {
        $origin_id = $this->stocked();

        try {
            $this->proposed('send_transfer', ['movement_id' => $origin_id, 'destination_process_id' => $this->origin_process->id]);
            $this->fail('Al mismo proceso y la misma referencia no hay traslado');
        } catch (McpFailure $failure) {
            $this->assertStringContainsString('destination_reference', $failure->payload['message']);
        }
    }

    public function test_all_the_units_can_be_passed_to_another_reference_in_the_same_process(): void
    {
        $origin_id = $this->stocked();
        $target = $this->otherReference();
        ['message' => $message, 'card' => $card] = $this->proposed('send_transfer', ['movement_id' => $origin_id, 'destination_detail_id' => $target->id]);

        $this->assertSame($this->origin_process->name, $card['from']);
        $this->assertSame($this->origin_process->name, $card['to']);
        $this->assertSame($this->curve->model->code.'-A · MEDELLIN', $card['target']);
        $this->assertSame(['Talla ZTEST TALLA 1: 20 unidades', 'Talla ZTEST TALLA 2: 20 unidades', 'Talla ZTEST TALLA 3: 5 unidades', 'Total: 45 unidades'], $card['summary']);

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.units', 45);

        $sent = $this->sent();
        $this->assertSame(MovementDetail::PENDING, $sent->status);
        $this->assertSame($target->id, (int) $sent->movement->production_order_detail_id);
        $this->assertSame($this->origin_process->id, (int) $sent->movement->model_id);
        $this->assertSame('assistant', $sent->audits()->latest('id')->first()->origin);
    }

    public function test_passing_to_the_same_reference_or_to_something_that_is_not_a_product_makes_no_card(): void
    {
        $origin_id = $this->stocked();

        foreach ([$this->curve->id, 999999999] as $detail_id) {
            try {
                $this->proposed('send_transfer', ['movement_id' => $origin_id, 'destination_detail_id' => $detail_id]);
                $this->fail('Una referencia que no recibe no debe tener tarjeta');
            } catch (McpFailure) {
                $this->assertNull($this->sent());
            }
        }
    }

    public function test_the_sizes_of_the_other_reference_must_be_sizes_of_its_brand(): void
    {
        $origin_id = $this->stocked();
        $target = $this->otherReference();
        $target->model->trademark->sizes()->sync([$this->sizes[1]->id, $this->sizes[2]->id]);

        try {
            $this->proposed('send_transfer', ['movement_id' => $origin_id, 'destination_detail_id' => $target->id]);
            $this->fail('Una talla que la otra referencia no maneja no debe tener tarjeta');
        } catch (McpFailure $failure) {
            $this->assertStringContainsString('ZTEST TALLA 3', $failure->payload['message']);
            $this->assertStringContainsString('only_listed', $failure->payload['message']);
        }

        ['card' => $card] = $this->proposed('send_transfer', ['movement_id' => $origin_id, 'destination_detail_id' => $target->id, 'quantities' => [['size_id' => $this->sizes[1]->id, 'quantity' => 20], ['size_id' => $this->sizes[2]->id, 'quantity' => 20]], 'only_listed' => true]);
        $this->assertSame('Total: 40 unidades', end($card['summary']));
    }

    public function test_a_size_with_no_units_at_all_makes_no_card(): void
    {
        $origin_id = $this->stocked();
        MovementDetail::query()->where('movement_id', $origin_id)->update(['status' => MovementDetail::DECLINED]);

        $this->expectException(McpFailure::class);
        $this->proposed('send_transfer', $this->sendData($origin_id, ['quantities' => [['size_id' => $this->sizes[3]->id, 'quantity' => 6]]]));
    }

    public function test_a_destination_that_is_not_valid_returns_the_valid_ones(): void
    {
        $origin_id = $this->stocked();
        $other = $this->make('Process', ['name' => 'ZTEST PROCESO AJENO', 'description' => 'ZTEST', 'settings' => $this->origin_process->settings]);

        try {
            $this->proposed('send_transfer', ['movement_id' => $origin_id, 'destination_process_id' => $other->id]);
            $this->fail('Un destino fuera de la cadena no debe tener tarjeta');
        } catch (McpFailure $failure) {
            $this->assertStringContainsString($this->destination_process->name, $failure->payload['message']);
        }
    }

    public function test_sending_needs_the_assigned_origin_process_the_route_permission_and_stock(): void
    {
        $origin_id = $this->stocked();
        $this->user->processes()->sync([$this->destination_process->id]);

        try {
            $this->proposed('send_transfer', $this->sendData($origin_id));
            $this->fail('Sin el proceso de origen asignado no debe haber tarjeta');
        } catch (McpFailure) {
            $this->user->processes()->sync([$this->origin_process->id]);
        }

        $this->user->revokePermissionTo('movements.save');

        try {
            $this->proposed('send_transfer', $this->sendData($origin_id));
            $this->fail('Sin movements.save no debe haber tarjeta');
        } catch (McpFailure) {
            $this->user->givePermissionTo('movements.save');
        }

        MovementDetail::query()->where('movement_id', $origin_id)->update(['status' => MovementDetail::DECLINED]);

        $this->expectException(McpFailure::class);
        $this->proposed('send_transfer', $this->sendData($origin_id));
    }

    public function test_the_send_ticket_cannot_be_used_twice(): void
    {
        $origin_id = $this->stocked();
        ['message' => $message, 'card' => $card] = $this->proposed('send_transfer', $this->sendData($origin_id));

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');

        $this->assertSame(1, MovementDetail::query()->where('model_type', Movement::class)->where('model_id', $this->transfer->model_id)->where('id', '!=', $this->transfer->id)->count());
    }

    public function test_the_stock_changing_before_confirming_is_checked_again_by_the_real_route(): void
    {
        $origin_id = $this->stocked();
        ['message' => $message, 'card' => $card] = $this->proposed('send_transfer', $this->sendData($origin_id));

        $other = $this->make('MovementDetail', ['movement_id' => $this->transfer->movement_id, 'model_type' => Movement::class, 'model_id' => $origin_id, 'status' => MovementDetail::PENDING]);
        $this->make('MovementDetailQuantity', ['movement_detail_id' => $other->id, 'size_id' => $this->sizes[1]->id, 'quantity' => 15]);

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'error');
        $this->assertSame($other->id, $this->sent()->id, 'no se creó otro traslado: el último sigue siendo el que ya existía');
    }

    public function test_a_transfer_that_is_no_longer_pending_leaves_the_card_in_error_and_never_back_to_pending(): void
    {
        ['message' => $message, 'card' => $card] = $this->proposed();
        MovementDetail::whereKey($this->transfer->id)->update(['status' => MovementDetail::DECLINED]);

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'error')
            ->assertJsonPath('data.result', 'Solo se pueden aprobar movimientos que estén pendientes.');

        $this->assertSame('error', $message->fresh()->meta['action']['status']);
        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'error');
        $this->assertSame(MovementDetail::DECLINED, $this->transfer->fresh()->status);
    }

    public function test_cancelling_changes_nothing_and_the_ticket_cannot_be_used_again(): void
    {
        ['message' => $message, 'card' => $card] = $this->proposed();

        $this->cancel($message, $card)->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(MovementDetail::PENDING, $this->transfer->fresh()->status);
    }

    public function test_a_confirmed_card_is_not_executed_twice(): void
    {
        ['message' => $message, 'card' => $card] = $this->proposed();

        $this->confirm($message, $card)->assertOk();
        $audits = $this->transfer->audits()->count();

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->assertSame($audits, $this->transfer->audits()->count());
    }

    public function test_the_card_expires_after_the_configured_minutes(): void
    {
        config(['assistant_chat.write.ticket_minutes' => 30]);
        ['message' => $message, 'card' => $card] = $this->proposed();

        $this->travel(31)->minutes();

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'expired');
        $this->assertSame(MovementDetail::PENDING, $this->transfer->fresh()->status);
        $this->assertSame('expired', $message->fresh()->meta['action']['status']);
    }

    public function test_another_person_cannot_use_the_card(): void
    {
        ['message' => $message, 'card' => $card] = $this->proposed();
        $other = $this->makeUser(['assistant.chat', 'assistant.chat.write', 'movements.approve']);

        $this->confirm($message, $card, [], $other)->assertStatus(422)->assertJsonValidationErrors(['ticket']);
        $this->assertSame(MovementDetail::PENDING, $this->transfer->fresh()->status);
    }

    public function test_confirming_needs_the_write_permission_and_the_route_permission(): void
    {
        ['message' => $message, 'card' => $card] = $this->proposed();

        $this->confirm($message, $card, [], $this->makeUser(['assistant.chat']))->assertForbidden();

        $this->user->revokePermissionTo('movements.approve');
        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'error');
        $this->assertSame(MovementDetail::PENDING, $this->transfer->fresh()->status);
    }

    public function test_confirming_and_cancelling_do_not_count_in_the_daily_limit_and_work_when_it_is_reached(): void
    {
        $service = new AssistantChatService;
        ['message' => $message, 'card' => $card] = $this->proposed();

        foreach (range(1, (int) config('assistant_chat.messages_per_day')) as $ignored) {
            $service->countMessage($this->user);
        }

        $this->assertTrue($service->limitReached($this->user));
        $used = $service->usage($this->user)['used'];

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');

        $this->assertSame($used, $service->usage($this->user)['used']);
        RateLimiter::clear('x');
    }

    public function test_the_conversation_shows_the_card_without_the_history_line(): void
    {
        ['message' => $message, 'card' => $card] = $this->proposed();
        $this->confirm($message, $card)->assertOk();

        $route = Route::getRoutes()->getByAction('App\\Http\\Controllers\\AssistantChatController@conversation');
        $response = $this->getJson('/'.str_replace('{id}', $this->conversation_id, $route->uri()))->assertOk();

        $shown = collect($response->json('data.messages'))->firstWhere('id', $message->id);

        $this->assertSame('confirmed', $shown['action']['status']);
        $this->assertArrayNotHasKey('history_line', $shown['action']);
    }

    public function test_the_result_goes_into_the_history_without_two_assistant_messages_in_a_row(): void
    {
        ['message' => $message, 'card' => $card] = $this->proposed();
        $this->confirm($message, $card)->assertOk();

        ConversationMessage::query()->create([
            'id' => (string) Str::orderedUuid(),
            'conversation_id' => $this->conversation_id,
            'participant_type' => 'user',
            'participant_id' => $this->user->id,
            'agent' => 'KanriAssistant',
            'role' => 'user',
            'content' => 'Ahora dime cuántos traslados quedan pendientes.',
            'attachments' => [],
            'steps' => [],
            'usage' => [],
            'meta' => [],
            'status' => 'completed',
        ]);

        $history = (new CompletedConversationStore(config('ai.conversations.connection')))->getLatestConversationMessages($this->conversation_id, 20);
        $roles = $history->map(fn ($item) => $item->role instanceof \BackedEnum ? $item->role->value : $item->role)->values()->all();

        $this->assertNotEmpty($roles);

        foreach (array_slice($roles, 1) as $index => $role) {
            $this->assertNotSame($roles[$index], $role, 'Dos mensajes seguidos del mismo rol: '.implode(',', $roles));
        }

        $assistant = $history->first(fn ($item) => $item instanceof AssistantMessage && str_contains($item->content, 'Revisa la tarjeta.'));
        $this->assertStringContainsString('Resultado de la tarjeta: la persona la confirmó', $assistant->content);
        $this->assertSame('user', $roles[count($roles) - 1]);
    }

    public function test_the_tool_leaves_the_card_for_the_turn_and_reports_a_rejected_proposal_without_one(): void
    {
        $tool = new ProposeAction($this->user, 'run-herramienta', $this->conversation_id);

        $answer = json_decode((string) $tool->handle(new ToolRequest(['action' => 'decline_transfer', 'movement_detail_id' => $this->transfer->id])), true);

        $this->assertTrue($answer['ok']);
        $this->assertStringContainsString('motivo', $answer['message']);
        $this->assertSame('decline_transfer', $this->actions()->registered('run-herramienta')['action']);
        $this->assertSame(['Rechazas el traslado completo (35 unidades)'], $answer['resumen']);
        $this->assertCount(3, $answer['tallas']);
        $this->assertFalse($this->actions()->registered('run-herramienta')['show_curve']);

        $with_curve = json_decode((string) (new ProposeAction($this->user, 'run-curva', $this->conversation_id))->handle(new ToolRequest(['action' => 'approve_transfer', 'movement_detail_id' => $this->transfer->id, 'show_curve' => true])), true);
        $this->assertTrue($with_curve['ok']);
        $this->assertTrue($this->actions()->registered('run-curva')['show_curve']);

        $again = json_decode((string) $tool->handle(new ToolRequest(['action' => 'approve_transfer', 'movement_detail_id' => $this->transfer->id])), true);
        $this->assertFalse($again['ok']);

        $rejected = json_decode((string) (new ProposeAction($this->user, 'run-otro', $this->conversation_id))->handle(new ToolRequest(['action' => 'approve_transfer', 'movement_detail_id' => 999999999])), true);
        $this->assertFalse($rejected['ok']);
        $this->assertNull($this->actions()->registered('run-otro'));
    }
}
