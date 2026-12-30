<?php

namespace Tests\Feature;

use App\Assistant\Agents\KanriAssistant;
use App\Assistant\Tools\Write\ProposeAction;
use App\Mcp\McpFailure;
use App\Models\Permission;
use App\Models\Process;
use App\Models\Productivity;
use App\Models\User;
use App\Services\AssistantActionService;
use App\Services\AssistantChatService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Tools\Request as ToolRequest;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Blessi crea, ajusta y desactiva turnos (etapa 2 de productividad): Blessi manda nombres y fechas, Kanri busca el proceso entre los
 * asignados y el turno, arma la tarjeta y la confirmación ejecuta la misma ruta de la pantalla con el origen «Asistente».
 */
class AssistantShiftActionTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    private const DAY = '2037-06-20';

    private User $user;

    private string $conversation_id;

    private Process $lots_process;

    private Process $other_process;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->makeLot();
        Carbon::setTestNow(Carbon::parse('2037-06-01 09:00:00'));

        $settings = fn (string $measurement) => ['subprocesses' => false, 'in_technical_sheet' => true, 'in_production_order' => true, 'color' => null, 'any_workstation' => false, 'reprocesses' => false, 'holding' => false, 'productivity_measurement' => $measurement];
        $this->process->settings = array_merge((array) json_decode(json_encode($this->process->settings), true), ['productivity_measurement' => 'units']);
        $this->process->save();
        $this->lots_process = $this->make('Process', ['name' => 'ZTEST PROCESO LOTES', 'description' => 'ZTEST', 'settings' => $settings('lots')]);
        $this->other_process = $this->make('Process', ['name' => 'ZTEST PROCESO AJENO', 'description' => 'ZTEST', 'settings' => $settings('units')]);

        Permission::firstOrCreate(['name' => 'assistant.chat.write'], ['title' => 'ZTEST ESCRIBIR CON BLESSI', 'description' => 'ZTEST']);
        $this->user = $this->makeUser(['assistant.chat', 'assistant.chat.write', 'productivity.store', 'productivity.update', 'productivity.delete']);
        $this->user->processes()->sync([$this->process->id, $this->lots_process->id]);
        $this->actingAs($this->user, 'sanctum');

        $this->conversation_id = (new AssistantChatService)->startConversation($this->user, 'Crea el turno');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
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

    private function confirm(ConversationMessage $message, array $card, ?User $as = null)
    {
        $route = Route::getRoutes()->getByAction('App\\Http\\Controllers\\AssistantChatController@confirm');

        return $this->actingAs($as ?? $this->user, 'sanctum')->postJson('/'.str_replace('{message_id}', $message->id, $route->uri()), ['ticket' => $card['ticket']]);
    }

    private function shift(Process $process, string $start = '08:00', string $end = '17:00', string $date = self::DAY): Productivity
    {
        $shift = new Productivity;
        $shift->model_type = Process::class;
        $shift->model_id = $process->id;
        $shift->date = $date;
        $shift->start_time = $start;
        $shift->end_time = $end;
        $shift->settings = ['goal_hour' => 300];
        $shift->save();

        return $shift;
    }

    private function create(array $extra = []): array
    {
        return $this->proposed('create_shift', $extra + ['process' => 'ztest proceso lotes', 'date' => self::DAY, 'start_time' => '8:00', 'end_time' => '17:00']);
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

    public function test_creating_a_shift_builds_the_card_in_kanri_and_confirming_saves_it_with_the_assistant_origin(): void
    {
        ['message' => $message, 'card' => $card] = $this->create(['hourly_goal' => 120]);

        $this->assertSame('create', $card['kind']);
        $this->assertSame('Crear turno', $card['title']);
        $this->assertSame('Crear', $card['confirm_label']);
        $this->assertSame('ZTEST PROCESO LOTES · sábado 20 de junio', $card['reference']);
        $this->assertSame('08:00 a 17:00', $card['detail']);
        $this->assertSame(['Horario: 08:00 a 17:00', 'Meta por hora: 120'], $card['summary']);
        $this->assertSame('Listo: el turno de ZTEST PROCESO LOTES del sábado 20 de junio quedó creado.', $card['done']);
        $this->assertSame([], $card['editable']);
        $this->assertFalse($card['show_curve']);
        $this->assertSame(0, Productivity::where('model_id', $this->lots_process->id)->count(), 'proponer no guarda nada');

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');

        $shift = Productivity::where('model_id', $this->lots_process->id)->firstOrFail();
        $this->assertSame('2037-06-20', $shift->date->toDateString());
        $this->assertSame('08:00:00', $shift->start_time);
        $this->assertSame('17:00:00', $shift->end_time);
        $this->assertEquals(120, $shift->settings->goal_hour);
        $this->assertSame('assistant', $shift->audits()->latest('id')->first()->origin);
        $this->assertArrayNotHasKey('units', $message->fresh()->meta['action'], 'un turno no lleva unidades');
        $this->assertSame($card['done'], $message->fresh()->meta['action']['result']);
    }

    public function test_the_goal_is_required_only_when_the_process_is_measured_by_lots(): void
    {
        $message = $this->failure(fn () => $this->create());
        $this->assertStringContainsString('obligatorio cuando el proceso se mide por lotes', $message);

        $this->assertSame('create', $this->proposed('create_shift', ['process' => 'ZTEST PROCESO LOTES', 'date' => self::DAY, 'start_time' => '08:00', 'end_time' => '17:00', 'hourly_goal' => 50])['card']['kind']);

        $this->process->refresh();
        $this->assertSame('create', $this->proposed('create_shift', ['process' => $this->process->name, 'date' => self::DAY, 'start_time' => '08:00', 'end_time' => '17:00'])['card']['kind'], 'por unidades la meta es opcional');
    }

    public function test_missing_hours_or_date_are_never_assumed(): void
    {
        foreach ([['start_time', 'hora de inicio'], ['end_time', 'hora de fin'], ['date', 'fecha']] as [$field, $word]) {
            $data = ['process' => $this->process->name, 'date' => self::DAY, 'start_time' => '08:00', 'end_time' => '17:00', 'hourly_goal' => 100];
            unset($data[$field]);

            $this->assertStringContainsString($word, $this->failure(fn () => $this->actions()->propose($this->user, (string) Str::uuid(), $this->conversation_id, 'create_shift', $data)), $field);
        }

        $this->assertStringContainsString('hora de inicio', $this->failure(fn () => $this->create(['start_time' => '25:99'])));
        $this->assertStringContainsString('fecha', $this->failure(fn () => $this->create(['date' => '20/06/2037'])));
    }

    public function test_the_process_comes_from_the_assigned_ones_and_a_missing_one_has_to_be_asked(): void
    {
        $this->assertStringContainsString('no tiene asignado el proceso', $this->failure(fn () => $this->create(['process' => $this->other_process->name])));
        $this->assertStringContainsString('Tiene asignados', $this->failure(fn () => $this->create(['process' => ''])));

        $this->user->processes()->sync([$this->process->id]);
        $card = $this->proposed('create_shift', ['date' => self::DAY, 'start_time' => '08:00', 'end_time' => '17:00'], $this->user->fresh())['card'];

        $this->assertStringStartsWith($this->process->name, $card['reference'], 'con un solo proceso asignado es ese');

        $none = $this->makeUser(['assistant.chat', 'assistant.chat.write', 'productivity.store']);
        $this->assertStringContainsString('no tiene procesos asignados', $this->failure(fn () => $this->actions()->propose($none, (string) Str::uuid(), $this->conversation_id, 'create_shift', ['process' => 'X', 'date' => self::DAY, 'start_time' => '08:00', 'end_time' => '17:00'])));
    }

    public function test_what_the_screen_rejects_the_card_rejects_too(): void
    {
        $this->assertStringContainsString('anteriores a hoy', $this->failure(fn () => $this->create(['date' => '2037-05-31', 'hourly_goal' => 10])));

        $this->shift($this->lots_process, '08:00', '12:00');
        $this->assertStringContainsString('se cruza', $this->failure(fn () => $this->create(['start_time' => '11:00', 'hourly_goal' => 10])));

        $without = $this->makeUser(['assistant.chat', 'assistant.chat.write']);
        $without->processes()->sync([$this->lots_process->id]);
        $this->assertStringContainsString('permiso', mb_strtolower($this->failure(fn () => $this->actions()->propose($without, (string) Str::uuid(), $this->conversation_id, 'create_shift', ['process' => $this->lots_process->name, 'date' => self::DAY, 'start_time' => '14:00', 'end_time' => '16:00', 'hourly_goal' => 10]))));
    }

    public function test_updating_shows_before_and_after_and_confirming_changes_only_that(): void
    {
        $shift = $this->shift($this->lots_process);

        ['message' => $message, 'card' => $card] = $this->proposed('update_shift', ['process' => $this->lots_process->name, 'date' => self::DAY, 'new_end_time' => '18:30', 'hourly_goal' => 350]);

        $this->assertSame('update', $card['kind']);
        $this->assertSame('Ajustar', $card['confirm_label']);
        $this->assertSame(['Hora de fin: 17:00 → 18:30', 'Meta por hora: 300 → 350'], $card['summary']);
        $this->assertSame('08:00 a 17:00', $card['detail']);
        $this->assertSame('Listo: el turno de ZTEST PROCESO LOTES del sábado 20 de junio quedó ajustado.', $card['done']);

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');

        $fresh = $shift->fresh();
        $this->assertSame('08:00:00', $fresh->start_time);
        $this->assertSame('18:30:00', $fresh->end_time);
        $this->assertEquals(350, $fresh->settings->goal_hour);
        $this->assertSame('assistant', $fresh->audits()->latest('id')->first()->origin);
    }

    public function test_updating_without_saying_what_changes_or_with_nothing_new_is_refused(): void
    {
        $this->shift($this->lots_process);

        $this->assertStringContainsString('qué cambiar', $this->failure(fn () => $this->proposed('update_shift', ['process' => $this->lots_process->name, 'date' => self::DAY])));
        $this->assertStringContainsString('ningún cambio', $this->failure(fn () => $this->proposed('update_shift', ['process' => $this->lots_process->name, 'date' => self::DAY, 'new_end_time' => '17:00'])));
        $this->assertStringContainsString('No encontré un turno', $this->failure(fn () => $this->proposed('update_shift', ['process' => $this->lots_process->name, 'date' => '2037-06-25', 'new_end_time' => '18:00'])));
    }

    public function test_two_shifts_the_same_day_need_the_start_hour(): void
    {
        $this->shift($this->lots_process, '06:00', '10:00');
        $afternoon = $this->shift($this->lots_process, '14:00', '18:00');

        $message = $this->failure(fn () => $this->proposed('update_shift', ['process' => $this->lots_process->name, 'date' => self::DAY, 'new_end_time' => '19:00']));
        $this->assertStringContainsString('2 turnos', $message);
        $this->assertStringContainsString('06:00 a 10:00, 14:00 a 18:00', $message);

        ['card' => $card] = $this->proposed('update_shift', ['process' => $this->lots_process->name, 'date' => self::DAY, 'start_time' => '14:00', 'new_end_time' => '19:00']);
        $this->assertSame('14:00 a 18:00', $card['detail']);
        $this->assertSame(['Hora de fin: 18:00 → 19:00'], $card['summary']);
        $this->assertNotNull($afternoon->fresh());
    }

    public function test_an_in_progress_shift_only_changes_its_end_hour(): void
    {
        $shift = $this->shift($this->lots_process, '08:00', '17:00', '2037-06-01');

        $this->assertSame(Productivity::IN_PROGRESS, $shift->fresh()->status);
        $this->assertStringContainsString('en curso', $this->failure(fn () => $this->proposed('update_shift', ['process' => $this->lots_process->name, 'date' => '2037-06-01', 'new_date' => '2037-06-02'])));

        ['card' => $card] = $this->proposed('update_shift', ['process' => $this->lots_process->name, 'date' => '2037-06-01', 'new_end_time' => '18:00']);
        $this->assertSame(['Hora de fin: 17:00 → 18:00'], $card['summary']);
    }

    public function test_moving_a_shift_with_scheduled_works_says_so_and_the_screen_rules_still_apply(): void
    {
        $shift = $this->shift($this->lots_process, '08:00', '17:00');
        $this->make('ProductivityDetail', [
            'productivity_id' => $shift->id,
            'model_type' => $this->station::class,
            'model_id' => $this->station->id,
            'production_order_id' => $this->order->id,
            'rule_id' => $this->rule->id,
            'start' => self::DAY.' 09:00:00',
            'settings' => ['scheduled' => ['start' => self::DAY.' 09:00:00', 'end' => self::DAY.' 10:00:00', 'minutes' => 60, 'units' => 10]],
        ]);

        ['message' => $message, 'card' => $card] = $this->proposed('update_shift', ['process' => $this->lots_process->name, 'date' => self::DAY, 'new_date' => '2037-06-21']);

        $this->assertStringContainsString('El trabajo programado del turno se mueve con el nuevo horario', implode(' ', $card['summary']));

        ['card' => $end_only] = $this->proposed('update_shift', ['process' => $this->lots_process->name, 'date' => self::DAY, 'new_end_time' => '18:00']);
        $this->assertStringContainsString('La programación del turno no cambia', implode(' ', $end_only['summary']));

        $this->assertStringContainsString('fuera del turno', $this->failure(fn () => $this->proposed('update_shift', ['process' => $this->lots_process->name, 'date' => self::DAY, 'new_end_time' => '09:30'])));

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->assertSame('2037-06-21', $shift->fresh()->date->toDateString());
    }

    public function test_deactivating_shows_the_screen_word_and_confirming_deactivates_it(): void
    {
        $shift = $this->shift($this->lots_process);

        ['message' => $message, 'card' => $card] = $this->proposed('delete_shift', ['process' => $this->lots_process->name, 'date' => self::DAY]);

        $this->assertSame('deactivate', $card['kind']);
        $this->assertSame('Desactivar turno', $card['title']);
        $this->assertSame('Desactivar', $card['confirm_label']);
        $this->assertSame('Listo: el turno de ZTEST PROCESO LOTES del sábado 20 de junio quedó desactivado.', $card['done']);
        $this->assertStringNotContainsString('liminar', json_encode($card, JSON_UNESCAPED_UNICODE));
        $this->assertNull($shift->fresh()->deleted_at);

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');

        $this->assertNotNull(Productivity::withTrashed()->find($shift->id)->deleted_at);
        $this->assertSame('assistant', $shift->audits()->latest('id')->first()->origin);
    }

    public function test_a_shift_with_works_or_already_started_cannot_be_deactivated(): void
    {
        $with_works = $this->shift($this->lots_process);
        $this->make('ProductivityDetail', [
            'productivity_id' => $with_works->id,
            'model_type' => $this->station::class,
            'model_id' => $this->station->id,
            'production_order_id' => $this->order->id,
            'rule_id' => $this->rule->id,
            'start' => self::DAY.' 09:00:00',
            'settings' => ['scheduled' => ['start' => self::DAY.' 09:00:00', 'end' => self::DAY.' 10:00:00']],
        ]);
        $this->assertStringContainsString('programación o trabajo registrado', $this->failure(fn () => $this->proposed('delete_shift', ['process' => $this->lots_process->name, 'date' => self::DAY])));

        $this->shift($this->process, '08:00', '17:00', '2037-06-01');
        $this->assertStringContainsString('ya inició', $this->failure(fn () => $this->proposed('delete_shift', ['process' => $this->process->name, 'date' => '2037-06-01'])));
    }

    public function test_the_ticket_is_used_once_and_the_process_is_checked_again_when_confirming(): void
    {
        ['message' => $message, 'card' => $card] = $this->create(['hourly_goal' => 10]);

        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->confirm($message, $card)->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->assertSame(1, Productivity::where('model_id', $this->lots_process->id)->count(), 'una tarjeta confirmada no se ejecuta otra vez');

        ['message' => $second, 'card' => $second_card] = $this->create(['start_time' => '18:00', 'end_time' => '20:00', 'hourly_goal' => 10]);
        $this->user->processes()->sync([$this->process->id]);

        $this->confirm($second, $second_card, $this->user->fresh())->assertOk()->assertJsonPath('data.status', 'error');
        $this->assertSame(1, Productivity::where('model_id', $this->lots_process->id)->count(), 'sin el proceso asignado no se ejecuta');
    }

    public function test_the_tool_accepts_the_shift_fields_and_the_instructions_use_the_screen_words(): void
    {
        $tool = new ProposeAction($this->user, 'run-turno', $this->conversation_id);
        $answer = json_decode((string) $tool->handle(new ToolRequest(['action' => 'create_shift', 'process' => $this->lots_process->name, 'date' => self::DAY, 'start_time' => '08:00', 'end_time' => '17:00', 'hourly_goal' => 90])), true);

        $this->assertTrue($answer['ok']);
        $this->assertStringContainsString('UNA sola frase corta', $answer['message']);
        $this->assertSame('create_shift', $this->actions()->registered('run-turno')['action']);

        $rejected = json_decode((string) (new ProposeAction($this->user, 'run-malo', $this->conversation_id))->handle(new ToolRequest(['action' => 'create_shift', 'process' => $this->lots_process->name, 'date' => self::DAY, 'start_time' => '08:00', 'end_time' => '17:00'])), true);
        $this->assertFalse($rejected['ok']);
        $this->assertNull($this->actions()->registered('run-malo'));

        $instructions = (new KanriAssistant($this->user, 'claude-sonnet-5-5', false, $this->conversation_id, 'run'))->instructions();

        foreach (['TURNOS (crear, ajustar y desactivar', 'DESACTIVAR (delete_shift)', 'nunca «eliminar»', 'NUNCA las supongas', 'se mide por lotes', 'NUNCA significa que no haya datos'] as $text) {
            $this->assertStringContainsString($text, $instructions);
        }
    }
}
