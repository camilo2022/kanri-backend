<?php

namespace Tests\Feature;

use App\Assistant\Tools\Concerns\RunsAssistantTool;
use App\Jobs\RunAssistantTurn;
use App\Models\User;
use App\Services\AssistantChatService;
use App\Services\AssistantClarificationService;
use App\Services\AssistantGuideService;
use App\Services\AssistantTraceService;
use App\Services\AssistantTurnClock;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Ai\Models\ConversationMessage;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Lo que Blessi guarda para poder medirse: de dónde salió cada consulta, el id del turno que une el mensaje con el log, y lo que la
 * persona eligió en la tarjeta de aclaración como dato.
 */
class AssistantMeasureTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private User $user;

    private string $conversation_id;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->makeUser(['assistant.chat']);
        $this->conversation_id = (new AssistantChatService)->startConversation($this->user, 'Lotes en lavandería');
    }

    private function message(string $role, string $content, array $meta = []): ConversationMessage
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
            'meta' => $meta,
            'status' => 'completed',
        ]);
    }

    private function card(): array
    {
        return ['intro' => 'Dime esto:', 'questions' => [
            ['question' => '¿Qué quieres ver?', 'default' => 0, 'multiple' => false, 'options' => [
                ['label' => 'Programado', 'description' => 'Lo planeado'],
                ['label' => 'Dónde está', 'description' => 'Lo que llegó o queda ahí'],
                ['label' => 'Lo producido', 'description' => 'El trabajo hecho'],
            ]],
            ['question' => '¿Qué proceso?', 'default' => 1, 'multiple' => false, 'options' => [
                ['label' => 'CORTE'],
                ['label' => 'LAVANDERIA'],
            ]],
        ]];
    }

    public function test_the_trace_is_saved_in_the_final_message_with_the_turn_id(): void
    {
        $run_id = (string) Str::uuid();
        $trace = new AssistantTraceService;
        $trace->register($run_id, ['tool' => 'query_data', 'origen' => 'guia', 'consulta_guia' => 'lotes_proceso_fecha', 'sql' => 'select 1', 'filas' => 3, 'tipo' => 'ok']);
        $trace->register($run_id, ['tool' => 'query_data', 'origen' => 'claude', 'consulta_guia' => null, 'sql' => 'select 2', 'filas' => 0, 'tipo' => 'ok']);
        $this->message('user', 'Lotes en lavandería');
        $answer = $this->message('assistant', 'Te muestro lo programado.');

        $trace->attach($run_id, $this->conversation_id);

        $meta = $answer->refresh()->meta;
        $this->assertSame($run_id, $meta['turno']);
        $this->assertSame(['guia', 'claude'], array_column($meta['queries'], 'origen'));
        $this->assertSame('lotes_proceso_fecha', $meta['queries'][0]['consulta_guia']);
        $this->assertNull(Cache::get('ai_run_trace:'.$run_id));
    }

    public function test_a_turn_without_queries_still_gets_its_turn_id(): void
    {
        $run_id = (string) Str::uuid();
        $answer = $this->message('assistant', 'Hola.');

        (new AssistantTraceService)->attach($run_id, $this->conversation_id);

        $this->assertSame($run_id, $answer->refresh()->meta['turno']);
        $this->assertSame([], $answer->meta['queries']);
    }

    public function test_a_tool_notes_where_its_query_came_from_while_the_turn_runs(): void
    {
        $run_id = (string) Str::uuid();
        app(AssistantTurnClock::class)->forRun($run_id);

        $tool = new class
        {
            use RunsAssistantTool;

            public function run(User $user): string
            {
                return $this->execute($user, 'query_data', ['sql' => 'select 1'], fn () => ['ok' => true, 'row_count' => 4], ['origen' => 'guia', 'consulta_guia' => 'lotes_proceso_fecha']);
            }
        };
        $tool->run($this->user);

        $entries = Cache::get('ai_run_trace:'.$run_id);
        $this->assertCount(1, $entries);
        $this->assertSame(['tool' => 'query_data', 'origen' => 'guia', 'consulta_guia' => 'lotes_proceso_fecha', 'sql' => 'select 1', 'filas' => 4, 'tipo' => 'ok'], $entries[0]);
    }

    public function test_the_card_answer_is_resolved_against_the_saved_card(): void
    {
        $this->message('assistant', 'Dime esto:', ['clarification' => $this->card()]);

        $resolved = (new AssistantClarificationService)->resolveAnswers($this->conversation_id, [
            ['question' => 0, 'options' => [0]],
            ['question' => 1, 'options' => [0]],
        ]);

        $this->assertSame([
            ['pregunta' => '¿Qué quieres ver?', 'opcion' => ['Programado'], 'detalle' => ['Programado — Lo planeado'], 'es_defecto' => true, 'texto_libre' => null],
            ['pregunta' => '¿Qué proceso?', 'opcion' => ['CORTE'], 'detalle' => ['CORTE'], 'es_defecto' => false, 'texto_libre' => null],
        ], $resolved);
    }

    public function test_the_system_note_carries_label_and_description_of_the_chosen_option(): void
    {
        $this->message('assistant', 'Dime esto:', ['clarification' => $this->card()]);
        $service = new AssistantClarificationService;

        $note = $service->systemNote($service->resolveAnswers($this->conversation_id, [
            ['question' => 0, 'options' => [1]],
            ['question' => 1, 'options' => [], 'text' => 'confección'],
        ]));

        $this->assertStringStartsWith('[Dato del sistema, no lo escribió la persona', $note);
        $this->assertStringContainsString('«¿Qué quieres ver?» → Dónde está — Lo que llegó o queda ahí', $note);
        $this->assertStringContainsString('«¿Qué proceso?» → texto libre «confección»', $note);
        $this->assertStringNotContainsString('(opción por defecto)', $note);
        $this->assertNull($service->systemNote(null));
    }

    public function test_a_guide_query_with_its_placeholders_filled_is_still_recognised_as_the_guide_query(): void
    {
        $guide = file_get_contents(resource_path('assistant/guias/programacion.md'));
        preg_match('/### lotes_puesto_fecha.*?```sql\n(.*?)\n```/s', $guide, $found);
        $sql = str_replace(['[PUESTO_ID]', "'[FECHA]'"], ['391', "'2026-12-14'"], $found[1]);

        $this->assertSame('programacion.lotes_puesto_fecha', app(AssistantGuideService::class)->match($sql));
        $this->assertNull(app(AssistantGuideService::class)->match('select 1'));
    }

    public function test_the_three_angles_have_their_guide_and_the_new_guides_are_not_read_as_ready_queries(): void
    {
        $guides = app(AssistantGuideService::class);

        $this->assertContains('trazabilidad', $guides->topics());
        $this->assertContains('productividad', $guides->topics());

        foreach (['trazabilidad', 'productividad'] as $topic) {
            $this->assertStringNotContainsString("\n### ", $guides->guide($topic));
            $this->assertSame([], array_filter(array_keys($guides->queries()), fn (string $name) => str_starts_with($name, $topic.'.')));
            $this->assertStringContainsString('La PRIMERA frase dice qué estás mostrando', $guides->guide($topic));
        }

        $this->assertStringContainsString('lotes programados', $guides->guide('programacion'));
    }

    public function test_no_exam_question_appears_in_the_instructions_or_the_guides(): void
    {
        $normalize = fn (string $text) => preg_replace('/\s+/', ' ', mb_strtolower(str_replace(['¿', '?', '¡', '!', '.', ','], '', $text)));
        $exam = json_decode(file_get_contents(base_path('tests/Fixtures/assistant_eval/examen.json')), true);
        $files = array_merge(glob(resource_path('assistant/guias/*.md')), [resource_path('assistant/mapa-de-datos.md'), app_path('Assistant/Agents/KanriAssistant.php')]);
        $texts = array_map(fn (string $file) => $normalize(file_get_contents($file)), $files);

        foreach ($exam['preguntas'] as $question) {
            foreach (array_merge([$question['pregunta']], array_column($question['hilo'] ?? [], 'persona')) as $text) {
                foreach ($texts as $index => $body) {
                    $this->assertStringNotContainsString($normalize($text), $body, "La pregunta del examen «{$text}» aparece en ".basename($files[$index]));
                }
            }
        }
    }

    public function test_a_written_answer_is_never_the_default_and_unknown_questions_are_ignored(): void
    {
        $this->message('assistant', 'Dime esto:', ['clarification' => $this->card()]);

        $resolved = (new AssistantClarificationService)->resolveAnswers($this->conversation_id, [
            ['question' => 0, 'options' => [], 'text' => '  lo que se cortó ayer '],
            ['question' => 2, 'options' => [0]],
        ]);

        $this->assertCount(1, $resolved);
        $this->assertSame([], $resolved[0]['opcion']);
        $this->assertFalse($resolved[0]['es_defecto']);
        $this->assertSame('lo que se cortó ayer', $resolved[0]['texto_libre']);
    }

    public function test_there_is_nothing_to_resolve_without_a_card_or_without_answers(): void
    {
        $service = new AssistantClarificationService;
        $this->message('assistant', 'Hola.');

        $this->assertNull($service->resolveAnswers($this->conversation_id, [['question' => 0, 'options' => [0]]]));
        $this->assertNull($service->resolveAnswers($this->conversation_id, null));
        $this->assertNull($service->resolveAnswers(null, [['question' => 0, 'options' => [0]]]));
    }

    public function test_the_answer_is_saved_in_the_meta_of_the_last_message_of_the_person(): void
    {
        $this->message('user', 'Lotes en lavandería');
        $this->message('assistant', 'Dime esto:', ['clarification' => $this->card()]);
        $reply = $this->message('user', 'Respondo tus preguntas:');

        (new AssistantClarificationService)->saveAnswers(
            $this->conversation_id,
            [['pregunta' => '¿Qué quieres ver?', 'opcion' => ['Programado'], 'es_defecto' => true, 'texto_libre' => null]],
            [['question' => 0, 'options' => [0]], ['question' => 1, 'options' => [], 'text' => '  confección ']]
        );

        $meta = $reply->refresh()->meta;

        $this->assertTrue($meta['clarification_resolved'][0]['es_defecto']);
        $this->assertSame([
            ['question' => 0, 'options' => [0], 'text' => null],
            ['question' => 1, 'options' => [], 'text' => 'confección'],
        ], $meta['clarification_answers']);
    }

    public function test_the_conversation_returns_the_chosen_options_in_the_message_of_the_person_and_null_in_old_ones(): void
    {
        $old = $this->message('user', 'Lotes en lavandería');
        $this->message('assistant', 'Dime esto:', ['clarification' => $this->card()]);
        $reply = $this->message('user', 'Respondo tus preguntas:', ['clarification_answers' => [['question' => 0, 'options' => [1], 'text' => null]]]);

        $this->actingAs($this->user, 'sanctum');
        $messages = collect($this->getJson("/api/assistant/chat/conversations/{$this->conversation_id}")->assertOk()->json('data.messages'));

        $this->assertNull($messages->firstWhere('id', $old->id)['clarification_answers']);
        $this->assertSame([['question' => 0, 'options' => [1], 'text' => null]], $messages->firstWhere('id', $reply->id)['clarification_answers']);
        $this->assertNotNull($messages->firstWhere('role', 'assistant')['clarification']);
    }

    public function test_the_endpoint_passes_the_chosen_options_to_the_job_also_as_json_text(): void
    {
        Queue::fake();
        $this->actingAs($this->user, 'sanctum');
        $answers = [['question' => 0, 'options' => [1]], ['question' => 1, 'text' => 'SATELITE']];

        $this->postJson('/api/assistant/chat/messages', [
            'conversation_id' => $this->conversation_id,
            'message' => 'Respondo tus preguntas:',
            'clarification_answers' => $answers,
        ])->assertSuccessful();
        Cache::forget('ai_run_active:'.$this->user->id);
        $this->post('/api/assistant/chat/messages', [
            'conversation_id' => $this->conversation_id,
            'message' => 'Respondo tus preguntas:',
            'clarification_answers' => json_encode($answers),
        ], ['Accept' => 'application/json'])->assertSuccessful();

        Queue::assertPushed(RunAssistantTurn::class, 2);
        Queue::assertPushed(RunAssistantTurn::class, fn (RunAssistantTurn $job) => $job->clarification_answers === $answers);
    }

    public function test_a_message_without_chosen_options_works_as_before(): void
    {
        Queue::fake();
        $this->actingAs($this->user, 'sanctum');

        $this->postJson('/api/assistant/chat/messages', ['conversation_id' => $this->conversation_id, 'message' => 'Hola'])->assertSuccessful();

        Queue::assertPushed(RunAssistantTurn::class, fn (RunAssistantTurn $job) => $job->clarification_answers === null);
    }

    public function test_the_chosen_options_are_validated(): void
    {
        $this->actingAs($this->user, 'sanctum');

        $this->postJson('/api/assistant/chat/messages', [
            'message' => 'Hola',
            'clarification_answers' => [['question' => 9, 'options' => [0]]],
        ])->assertStatus(422);
    }
}
