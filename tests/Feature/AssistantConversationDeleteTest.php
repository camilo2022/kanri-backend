<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AssistantChatService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Eliminar una conversación con Blessi: se van sus mensajes y las filas guardadas de sus tablas; solo la borra su dueño y no
 * mientras Blessi está respondiendo en ella.
 */
class AssistantConversationDeleteTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private User $user;

    private string $conversation_id;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->makeUser(['assistant.chat']);
        $this->actingAs($this->user, 'sanctum');
        $this->conversation_id = (new AssistantChatService)->startConversation($this->user, 'Lotes de hoy');
    }

    private function answer(array $meta = []): ConversationMessage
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
            'meta' => $meta,
            'status' => 'completed',
        ]);
    }

    private function stored(): string
    {
        $token = bin2hex(random_bytes(20));
        $path = storage_path('app/temp/assistant/ds_chat_'.$token);

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        file_put_contents($path.'.jsonl', json_encode(['BO001-A', 200])."\n");
        file_put_contents($path.'.json', json_encode(['columns' => ['Lote', 'Unidades'], 'row_count' => 1, 'truncated' => false, 'user_id' => $this->user->id, 'created_at' => now()->timestamp]));
        $this->beforeApplicationDestroyed(fn () => array_map(fn ($file) => @unlink($file), [$path.'.jsonl', $path.'.json']));

        return $path;
    }

    public function test_deleting_removes_the_conversation_its_messages_and_the_rows_of_its_tables(): void
    {
        $path = $this->stored();
        $message = $this->answer(['tables' => [['token' => Str::after(basename($path), 'ds_chat_'), 'title' => 'Lotes', 'sql' => 'select 1', 'include_deleted' => false, 'total' => 1, 'truncated' => false, 'answered_at' => now()->toIso8601String()]]]);

        $this->deleteJson("/api/assistant/chat/conversations/{$this->conversation_id}")->assertOk();

        $this->assertNull(Conversation::query()->find($this->conversation_id));
        $this->assertNull(ConversationMessage::query()->find($message->id));
        $this->assertFileDoesNotExist($path.'.jsonl');
        $this->assertFileDoesNotExist($path.'.json');
    }

    public function test_nobody_else_can_delete_it(): void
    {
        $this->answer();
        $this->actingAs($this->makeUser(['assistant.chat']), 'sanctum');

        $this->deleteJson("/api/assistant/chat/conversations/{$this->conversation_id}")->assertNotFound();

        $this->assertNotNull(Conversation::query()->find($this->conversation_id));
    }

    public function test_it_is_not_deleted_while_blessi_is_answering_in_it(): void
    {
        $this->answer();
        $run_id = (string) Str::uuid();
        (new AssistantChatService)->putRun($run_id, ['user_id' => $this->user->id, 'conversation_id' => $this->conversation_id, 'status' => 'running']);
        Cache::put('ai_run_active:'.$this->user->id, $run_id, 60);

        $this->deleteJson("/api/assistant/chat/conversations/{$this->conversation_id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['id']);

        $this->assertNotNull(Conversation::query()->find($this->conversation_id));
        Cache::forget('ai_run_active:'.$this->user->id);
    }

    public function test_it_needs_the_chat_permission(): void
    {
        $this->actingAs($this->makeUser([]), 'sanctum');

        $this->deleteJson("/api/assistant/chat/conversations/{$this->conversation_id}")->assertForbidden();
    }
}
