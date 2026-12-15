<?php

namespace Tests\Feature;

use App\Ai\Tools\ShowTransfers;
use App\Models\User;
use App\Services\AssistantChatService;
use App\Services\AssistantTransferService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Tools\Request as ToolRequest;
use Tests\Support\MakesPeople;
use Tests\Support\MakesTransfers;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Los traslados pendientes que Blessi muestra como tablas de curva: los datos los arma Kanri, no Claude.
 */
class AssistantTransferTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesTransfers, MakesUsers;

    private User $user;

    private string $conversation_id;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->makeTransfer();

        $this->user = $this->makeUser(['assistant.chat', 'movements.all']);
        $this->actingAs($this->user, 'sanctum');
        $this->conversation_id = (new AssistantChatService)->startConversation($this->user, 'Qué traslados hay pendientes');
    }

    private function service(): AssistantTransferService
    {
        return app(AssistantTransferService::class);
    }

    private function tool(string $run_id = 'run-traslados'): ShowTransfers
    {
        return new ShowTransfers($this->user, $run_id);
    }

    private function answer(array $arguments, ?ShowTransfers $tool = null): array
    {
        return json_decode((string) ($tool ?? $this->tool())->handle(new ToolRequest($arguments)), true);
    }

    private function message(string $content): ConversationMessage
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

    public function test_the_pending_transfer_comes_with_its_curve_in_order_and_its_total(): void
    {
        $rows = $this->service()->find($this->user, AssistantTransferService::ALL, null);

        $this->assertCount(1, $rows);
        $row = $rows[0];
        $this->assertSame($this->transfer->id, $row['id']);
        $this->assertStringEndsWith('-A', $row['reference']);
        $this->assertSame('ZTEST PROCESO ORIGEN', $row['from']);
        $this->assertSame('ZTEST PROCESO DESTINO', $row['to']);
        $this->assertSame('NACIONAL', $row['bodega']);
        $this->assertSame(35, $row['total']);
        $this->assertSame([['ZTEST TALLA 1', 10], ['ZTEST TALLA 2', 20], ['ZTEST TALLA 3', 5]], collect($row['sizes'])->map(fn ($size) => [$size['name'], $size['units']])->all());
    }

    public function test_mine_keeps_only_the_transfers_that_arrive_at_a_process_of_the_person(): void
    {
        $this->user->processes()->sync([$this->origin_process->id]);
        $this->assertSame([], $this->service()->find($this->user, AssistantTransferService::MINE));
        $this->assertCount(1, $this->service()->find($this->user, AssistantTransferService::ALL));

        $this->user->processes()->sync([$this->destination_process->id]);
        $this->assertCount(1, $this->service()->find($this->user->fresh(), AssistantTransferService::MINE));
    }

    public function test_a_person_without_processes_sees_them_all_in_mine(): void
    {
        $this->assertCount(1, $this->service()->find($this->user, AssistantTransferService::MINE));
    }

    public function test_it_filters_by_reference_or_by_lot(): void
    {
        $reference = $this->service()->find($this->user, AssistantTransferService::ALL)[0]['reference'];
        [$code, $cut] = explode('-', $reference);

        $this->assertCount(1, $this->service()->find($this->user, AssistantTransferService::ALL, $code));
        $this->assertCount(1, $this->service()->find($this->user, AssistantTransferService::ALL, $code.'-'.$cut));
        $this->assertSame([], $this->service()->find($this->user, AssistantTransferService::ALL, $code.'-Z'));
        $this->assertSame([], $this->service()->find($this->user, AssistantTransferService::ALL, 'NOEXISTE999'));
    }

    public function test_approved_transfers_are_not_listed(): void
    {
        $this->transfer->newQuery()->whereKey($this->transfer->id)->update(['status' => 'Aprobado']);

        $this->assertSame([], $this->service()->find($this->user, AssistantTransferService::ALL));
    }

    public function test_a_person_without_permission_to_read_movements_gets_a_permission_answer(): void
    {
        $user = $this->makeUser(['assistant.chat']);
        $answer = json_decode((string) (new ShowTransfers($user, 'run-sin-permiso'))->handle(new ToolRequest(['scope' => 'all'])), true);

        $this->assertFalse($answer['ok']);
        $this->assertSame('permission', $answer['type']);
        $this->assertNull($this->service()->registered('run-sin-permiso'));
    }

    public function test_the_tool_registers_what_was_asked_and_gives_claude_only_a_summary(): void
    {
        $answer = $this->answer(['scope' => 'all']);

        $this->assertTrue($answer['ok']);
        $this->assertSame(1, $answer['count']);
        $this->assertSame(35, $answer['units']);
        $this->assertSame($this->transfer->id, $answer['traslados'][0]['id']);
        $this->assertSame('ZTEST TALLA 1 10, ZTEST TALLA 2 20, ZTEST TALLA 3 5', $answer['traslados'][0]['tallas']);
        $this->assertSame(['scope' => 'all', 'reference' => null, 'count' => 1, 'references' => 1, 'units' => 35], $this->service()->registered('run-traslados'));
    }

    public function test_with_many_transfers_claude_gets_only_the_counts_not_the_list(): void
    {
        foreach (range(1, 10) as $n) {
            $extra = $this->make('MovementDetail', ['movement_id' => $this->transfer->movement_id, 'model_type' => $this->transfer->model_type, 'model_id' => $this->transfer->model_id, 'status' => 'Pendiente']);
            $this->make('MovementDetailQuantity', ['movement_detail_id' => $extra->id, 'size_id' => $this->sizes[1]->id, 'quantity' => $n]);
        }

        $answer = $this->answer(['scope' => 'all']);

        $this->assertSame(11, $answer['count']);
        $this->assertSame(35 + 55, $answer['units']);
        $this->assertArrayNotHasKey('traslados', $answer);
        $this->assertSame(11, $this->service()->registered('run-traslados')['count']);
    }

    public function test_nothing_pending_is_said_without_registering_a_view(): void
    {
        $this->transfer->newQuery()->whereKey($this->transfer->id)->update(['status' => 'Aprobado']);

        $answer = $this->answer(['scope' => 'all']);

        $this->assertTrue($answer['ok']);
        $this->assertSame(0, $answer['count']);
        $this->assertNull($this->service()->registered('run-traslados'));
    }

    public function test_the_message_keeps_what_was_asked_and_the_endpoint_returns_the_current_transfers_without_ids(): void
    {
        $this->answer(['scope' => 'all']);
        $message = $this->message('Hay 1 traslado pendiente.');
        $attached = $this->service()->attach('run-traslados', $this->conversation_id);

        $this->assertSame($message->id, $attached['message_id']);
        $this->assertSame(1, $attached['transfers']['count']);
        $this->assertNull($this->service()->registered('run-traslados'));

        $response = $this->getJson("/api/assistant/chat/messages/{$message->id}/transfers")->assertOk();

        $response->assertJsonPath('data.count', 1)->assertJsonPath('data.units', 35)->assertJsonPath('data.original_count', 1);
        $transfer = $response->json('data.transfers.0');
        $this->assertArrayNotHasKey('id', $transfer);
        $this->assertSame(35, $transfer['total']);
        $this->assertSame('ZTEST PROCESO ORIGEN', $transfer['from']);
        $this->assertCount(3, $transfer['sizes']);
    }

    public function test_another_person_cannot_open_the_transfers_of_a_message(): void
    {
        $this->answer(['scope' => 'all']);
        $message = $this->message('Hay 1 traslado pendiente.');
        $this->service()->attach('run-traslados', $this->conversation_id);

        $this->actingAs($this->makeUser(['assistant.chat', 'movements.all']), 'sanctum');

        $this->getJson("/api/assistant/chat/messages/{$message->id}/transfers")->assertNotFound();
    }

    public function test_a_failed_turn_leaves_no_transfers_registered(): void
    {
        $this->answer(['scope' => 'all']);
        $this->assertNotNull($this->service()->registered('run-traslados'));

        $this->service()->discard('run-traslados');

        $this->assertNull($this->service()->attach('run-traslados', $this->conversation_id));
    }
}
