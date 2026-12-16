<?php

namespace Tests\Feature;

use App\Jobs\RunAssistantTurn;
use App\Models\User;
use App\Services\AssistantChatService;
use App\Services\AssistantTurnClock;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Ai\Models\ConversationMessage;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Detener la respuesta de Blessi: la corrida queda cancelada, el trabajo no sigue, no se guarda nada del turno y no cuenta en el límite.
 */
class AssistantCancelTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private User $user;

    private string $conversation_id;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->makeUser(['assistant.chat']);
        $this->actingAs($this->user, 'sanctum');
        $this->conversation_id = (new AssistantChatService)->startConversation($this->user, 'Pregunta equivocada');
    }

    private function service(): AssistantChatService
    {
        return new AssistantChatService;
    }

    private function makeRun(string $status = 'queued', ?User $user = null): string
    {
        $run_id = (string) Str::uuid();
        $this->service()->putRun($run_id, ['user_id' => ($user ?? $this->user)->id, 'conversation_id' => $this->conversation_id, 'status' => $status]);

        return $run_id;
    }

    private function message(string $role, string $content): ConversationMessage
    {
        return ConversationMessage::query()->create([
            'id' => (string) Str::orderedUuid(),
            'conversation_id' => $this->conversation_id,
            'participant_type' => 'user',
            'participant_id' => $this->user->id,
            'agent' => 'KanriAssistant',
            'role' => $role,
            'content' => $content,
            'attachments' => [],
            'steps' => [],
            'usage' => [],
            'meta' => [],
            'status' => 'completed',
        ]);
    }

    public function test_cancelling_a_run_in_progress_marks_it_and_frees_the_person(): void
    {
        $run_id = $this->makeRun('running');
        Cache::put('ai_run_active:'.$this->user->id, $run_id, now()->addMinutes(5));

        $this->assertSame('cancelled', $this->service()->cancelRun($this->user, $run_id));

        $this->assertSame('cancelled', $this->service()->findRun($run_id)['status']);
        $this->assertTrue(Cache::has('ai_run_cancel:'.$run_id));
        $this->assertNull(Cache::get('ai_run_active:'.$this->user->id));
    }

    public function test_cancelling_a_finished_run_changes_nothing(): void
    {
        foreach (['done', 'failed', 'cancelled'] as $status) {
            $run_id = $this->makeRun($status);

            $this->assertSame($status, $this->service()->cancelRun($this->user, $run_id));
            $this->assertFalse(Cache::has('ai_run_cancel:'.$run_id));
            $this->assertSame($status, $this->service()->findRun($run_id)['status']);
        }
    }

    public function test_the_clock_knows_when_its_run_was_stopped(): void
    {
        $run_id = $this->makeRun('running');
        $clock = new AssistantTurnClock;
        $clock->forRun($run_id);

        $this->assertFalse($clock->cancelled());

        $this->service()->cancelRun($this->user, $run_id);

        $this->assertTrue($clock->cancelled());
        $this->assertFalse((new AssistantTurnClock)->cancelled());
    }

    public function test_the_endpoint_cancels_only_a_run_of_the_same_person(): void
    {
        $run_id = $this->makeRun('queued');

        $this->postJson("/api/assistant/chat/runs/{$run_id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson("/api/assistant/chat/runs/{$run_id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');

        $other = $this->makeRun('queued', $this->makeUser(['assistant.chat']));
        $this->postJson("/api/assistant/chat/runs/{$other}/cancel")->assertNotFound();
        $this->assertSame('queued', $this->service()->findRun($other)['status']);

        $this->postJson('/api/assistant/chat/runs/no-existe/cancel')->assertNotFound();
    }

    public function test_it_needs_the_chat_permission(): void
    {
        $run_id = $this->makeRun('queued');
        $this->actingAs($this->makeUser([]), 'sanctum');

        $this->postJson("/api/assistant/chat/runs/{$run_id}/cancel")->assertForbidden();
    }

    public function test_the_stopped_turn_is_removed_from_the_conversation(): void
    {
        $before = $this->message('assistant', 'Respuesta de antes');
        $question = $this->message('user', 'Qué traslados hay de la referencia equivocada');
        $answer = $this->message('assistant', 'Respuesta que no se quería');

        $this->service()->discardTurn($this->conversation_id, 'Qué traslados hay de la referencia equivocada');

        $this->assertNotNull(ConversationMessage::find($before->id));
        $this->assertNull(ConversationMessage::find($question->id));
        $this->assertNull(ConversationMessage::find($answer->id));
    }

    public function test_a_question_that_does_not_match_is_never_removed(): void
    {
        $question = $this->message('user', 'Otra pregunta distinta');

        $this->service()->discardTurn($this->conversation_id, 'Qué traslados hay');

        $this->assertNotNull(ConversationMessage::find($question->id));
    }

    public function test_a_job_that_starts_after_the_stop_does_nothing_and_does_not_count(): void
    {
        $question = $this->message('user', 'Pregunta que ya no quiero');
        $run_id = $this->makeRun('queued');
        $this->service()->cancelRun($this->user, $run_id);
        $used = $this->service()->usage($this->user)['used'];

        (new RunAssistantTurn($run_id, $this->user->id, $this->conversation_id, 'Pregunta que ya no quiero', false))->handle();

        $this->assertSame('cancelled', $this->service()->findRun($run_id)['status']);
        $this->assertNull(ConversationMessage::find($question->id));
        $this->assertSame($used, $this->service()->usage($this->user)['used']);
    }
}
