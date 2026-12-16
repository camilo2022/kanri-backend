<?php

namespace Tests\Feature;

use App\Http\Resources\Assistant\Chat\AssistantChatTableResource;
use App\Models\User;
use App\Services\AssistantChatService;
use App\Services\AssistantTableService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Laravel\Ai\Models\ConversationMessage;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Dónde se dibuja una tabla de Blessi: directo en el chat (inline) hasta 10 filas, en una ventana (window) con más.
 */
class AssistantTableDisplayTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private User $user;

    private string $conversation_id;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->makeUser(['assistant.chat']);
        $this->conversation_id = (new AssistantChatService)->startConversation($this->user, 'Lotes');
    }

    private function service(): AssistantTableService
    {
        return app(AssistantTableService::class);
    }

    private function table(int $rows): array
    {
        return ['token' => bin2hex(random_bytes(20)), 'title' => 'Lotes', 'sql' => 'select 1', 'include_deleted' => false, 'groups' => [], 'row_count' => $rows, 'truncated' => false];
    }

    private function answer(): ConversationMessage
    {
        return ConversationMessage::query()->create([
            'id' => (string) Str::uuid7(),
            'conversation_id' => $this->conversation_id,
            'participant_type' => 'user',
            'participant_id' => $this->user->id,
            'agent' => 'KanriAssistant',
            'role' => 'assistant',
            'content' => 'Aquí está.',
            'attachments' => [],
            'steps' => [],
            'usage' => [],
            'meta' => [],
            'status' => 'completed',
        ]);
    }

    public function test_ten_rows_are_shown_inline_and_eleven_in_a_window(): void
    {
        $this->assertSame('inline', $this->service()->displayFor(1));
        $this->assertSame('inline', $this->service()->displayFor(10));
        $this->assertSame('window', $this->service()->displayFor(11));
        $this->assertSame('window', $this->service()->displayFor(5000));
    }

    public function test_the_limit_comes_from_the_config(): void
    {
        config(['assistant_chat.table_inline_max_rows' => 3]);

        $this->assertSame('inline', $this->service()->displayFor(3));
        $this->assertSame('window', $this->service()->displayFor(4));
    }

    public function test_the_display_is_saved_with_each_table_and_returned_in_the_summary(): void
    {
        $message = $this->answer();
        $this->service()->register('run-display', $this->table(10));
        $this->service()->register('run-display', $this->table(11));

        $attached = $this->service()->attach('run-display', $this->conversation_id);

        $this->assertSame($message->id, $attached['message_id']);
        $this->assertSame(['inline', 'window'], array_column($attached['tables'], 'display'));
        $this->assertSame(['inline', 'window'], array_column($message->refresh()->meta['tables'], 'display'));
    }

    public function test_an_old_message_without_display_is_decided_by_its_saved_total(): void
    {
        $old = ['tables' => [
            ['title' => 'Pocas', 'total' => 8, 'truncated' => false, 'answered_at' => '2026-12-01T10:00:00-05:00'],
            ['title' => 'Justas', 'total' => 10, 'truncated' => false, 'answered_at' => '2026-12-01T10:00:00-05:00'],
            ['title' => 'Muchas', 'total' => 25, 'truncated' => false, 'answered_at' => '2026-12-01T10:00:00-05:00'],
            ['title' => 'Cortada', 'total' => 5000, 'truncated' => true, 'answered_at' => '2026-12-01T10:00:00-05:00'],
        ]];

        $this->assertSame(['inline', 'inline', 'window', 'window'], array_column($this->service()->summaryOf($old), 'display'));
    }

    public function test_a_saved_display_wins_over_the_total(): void
    {
        $saved = ['tables' => [['title' => 'Guardada', 'total' => 50, 'display' => 'inline', 'truncated' => false, 'answered_at' => '2026-12-01T10:00:00-05:00']]];

        $this->assertSame('inline', $this->service()->summaryOf($saved)[0]['display']);
    }

    public function test_the_conversation_returns_the_display_of_every_table(): void
    {
        $message = $this->answer();
        $message->meta = ['tables' => [
            ['title' => 'Vieja', 'sql' => 'select 1', 'include_deleted' => false, 'groups' => [], 'total' => 4, 'truncated' => false, 'answered_at' => now()->toIso8601String()],
            ['title' => 'Nueva', 'sql' => 'select 1', 'include_deleted' => false, 'groups' => [], 'total' => 40, 'display' => 'window', 'truncated' => false, 'answered_at' => now()->toIso8601String()],
        ]];
        $message->save();

        $this->actingAs($this->user, 'sanctum');
        $tables = $this->getJson("/api/assistant/chat/conversations/{$this->conversation_id}")->assertOk()->json('data.messages.0.tables');

        $this->assertSame(['inline', 'window'], array_column($tables, 'display'));
    }

    public function test_merge_only_accepts_the_first_columns_in_a_row(): void
    {
        $columns = ['Referencia', 'Destino', 'Llegaron'];

        $this->assertSame(['Referencia'], $this->service()->mergeFor(['Referencia'], $columns));
        $this->assertSame(['Referencia', 'Destino'], $this->service()->mergeFor(['Destino', 'Referencia'], $columns));
        $this->assertSame([], $this->service()->mergeFor(['Destino'], $columns));
        $this->assertSame([], $this->service()->mergeFor(['Nada'], $columns));
    }

    public function test_merge_is_saved_with_the_table_in_the_message(): void
    {
        $message = $this->answer();
        $this->service()->register('run-layout', $this->table(12) + ['merge' => ['Referencia']]);
        $this->service()->attach('run-layout', $this->conversation_id);

        $saved = $message->refresh()->meta['tables'][0];

        $this->assertSame(['Referencia'], $saved['merge']);
    }

    public function test_the_table_resource_sends_merge_to_the_screen(): void
    {
        $table = (new AssistantChatTableResource([
            'title' => 'Lotes', 'columns' => ['Referencia', 'Destino'], 'groups' => [], 'merge' => ['Referencia'],
            'rows' => [], 'total' => 0, 'truncated' => false, 'original_total' => 0, 'answered_at' => null, 'loaded_at' => null, 'refreshed' => false,
        ]))->toArray(request());

        $this->assertSame(['Referencia'], $table['merge']);
    }
}
