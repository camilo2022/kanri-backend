<?php

namespace Tests\Feature;

use App\Ai\Agents\KanriAssistant;
use App\Ai\Tools\ProposeAction;
use App\Mcp\McpFailure;
use App\Models\MovementDetail;
use App\Models\Permission;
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
        $this->assertSame(['approve_transfer', 'decline_transfer', 'cancel_transfer'], array_keys($this->actions()->enabled()));

        $this->expectException(McpFailure::class);
        $this->actions()->propose($this->user, 'run', $this->conversation_id, 'send_transfer', ['movement_detail_id' => $this->transfer->id]);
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
        $this->assertNotContains('quantities', $card['editable']);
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
