<?php

namespace Tests\Feature;

use App\Assistant\Agents\KanriAssistant;
use App\Assistant\Tools\Conversation\AskClarification;
use App\Mcp\Support\SqlGate;
use App\Models\Process;
use App\Models\User;
use App\Services\AssistantAccessService;
use App\Services\AssistantClarificationService;
use App\Services\AssistantGuideService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Ai\Tools\Request as ToolRequest;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Lo que una persona puede ver desde Blessi lo calcula Kanri con sus permisos y sus procesos asignados: Gestión de producción se ve de
 * todos los procesos; el turno, la trazabilidad y lo producido, solo de los asignados. La tarjeta de aclaración solo ofrece lo que puede ver.
 */
class AssistantAccessTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private const MANAGEMENT = ['management.production.find'];

    private const SHIFT = ['productivity.find'];

    private Process $mine;

    private Process $foreign;

    protected function setUp(): void
    {
        parent::setUp();

        $settings = ['subprocesses' => false, 'in_technical_sheet' => true, 'in_production_order' => true, 'color' => null, 'any_workstation' => false, 'reprocesses' => false, 'holding' => false];
        $this->mine = $this->make('Process', ['name' => 'ZTEST PROPIO', 'description' => 'ZTEST', 'settings' => $settings]);
        $this->foreign = $this->make('Process', ['name' => 'ZTEST AJENÓ', 'description' => 'ZTEST', 'settings' => $settings]);
    }

    private function person(array $permissions, bool $assigned = true): User
    {
        $user = $this->makeUser(['assistant.chat', ...$permissions]);
        $user->processes()->sync($assigned ? [$this->mine->id] : []);

        return $user->fresh();
    }

    private function programmingCard(User $user, string $process, string $run_id = 'run-acceso'): array
    {
        $tool = new AskClarification($user, $run_id);

        return json_decode((string) $tool->handle(new ToolRequest(['intro' => 'Dime esto:', 'questions' => [[
            'question' => '¿Cuál programación?', 'chip' => 'Cuál', 'process' => $process, 'default' => 'Gestión de producción',
            'options' => [['label' => 'Gestión de producción', 'kind' => 'gestion'], ['label' => 'Turno', 'kind' => 'turno']],
        ]]])), true);
    }

    public function test_management_is_seen_in_every_process_and_the_rest_only_in_the_assigned_ones(): void
    {
        $access = app(AssistantAccessService::class);
        $user = $this->person([...self::MANAGEMENT, ...self::SHIFT, 'movements.all', 'productivity.productivity_details.all']);

        $this->assertSame(['gestion', 'turno', 'trazabilidad', 'producido'], $access->kindsFor($user, 'ztest propio'));
        $this->assertSame(['gestion'], $access->kindsFor($user, 'ZTEST AJENO'), 'sin tildes ni mayúsculas, y solo Gestión en el proceso ajeno');
        $this->assertSame([], $access->kindsFor($this->person(self::SHIFT, false), 'ZTEST PROPIO'), 'sin procesos asignados no ve nada por proceso');
        $this->assertNull($access->kindsFor($user, 'ZTEST NO EXISTE'));
    }

    public function test_the_management_permissions_alone_can_run_the_programming_queries(): void
    {
        $user = $this->makeUser(['assistant.chat', 'management.production.find', 'management.production.save']);
        $guide = app(AssistantGuideService::class)->guide('programacion');

        foreach (['lotes_proceso_fecha', 'totales_proceso_fecha', 'lotes_proceso_rango', 'estado_lote', 'colecciones_recientes'] as $name) {
            preg_match('/^### '.$name.'\b.*?```sql\n(.*?)\n```/ms', $guide, $match);
            $sql = preg_replace('/\[[A-Z_]+\]/', '1', str_replace(['[FECHA]', '[LUGAR_EXCLUIDO]'], ['2037-06-16', 'NINGUNO'], $match[1]));

            $this->assertNotEmpty(app(SqlGate::class)->prepare($user, $sql)['sql'], $name);
        }
    }

    public function test_a_leader_can_run_the_queries_of_his_shift_and_of_what_the_planner_left(): void
    {
        $user = $this->person(['productivity.all', 'productivity.find', 'productivity.productivity_details.all', 'productivity.productivity_details.store']);
        $guide = app(AssistantGuideService::class)->guide('turnos');

        foreach (['turnos_proceso', 'falta_programar_turno'] as $name) {
            preg_match('/^### '.$name.'\b.*?```sql\n(.*?)\n```/ms', $guide, $match);
            $sql = preg_replace('/\[[A-Z_]+\]/', '1', str_replace(['[FECHA]', '[DESDE]', '[HASTA]', '[NOMBRE_PROCESO]'], ['2037-06-16', '2037-06-16', '2037-06-16', 'ZTEST PROPIO'], $match[1]));

            $this->assertNotEmpty(app(SqlGate::class)->prepare($user, $sql)['sql'], $name);
        }
    }

    public function test_what_is_missing_is_the_process_or_the_permission(): void
    {
        $access = app(AssistantAccessService::class);

        $this->assertStringContainsString('No tienes asignado el proceso ZTEST AJENÓ', $access->denial($this->person(self::SHIFT), 'ztest ajeno', ['programacion']));
        $this->assertStringContainsString('No tienes permiso para ver esa información', $access->denial($this->person([]), 'ZTEST AJENO', ['programacion']));
        $this->assertStringContainsString('No tienes asignado el proceso ZTEST AJENÓ', $access->denial($this->person([...self::MANAGEMENT, ...self::SHIFT]), 'ZTEST AJENO', ['turno']), 'el turno de un proceso ajeno, aunque tenga Gestión');
    }

    public function test_the_context_says_what_the_person_can_see(): void
    {
        $both = (new KanriAssistant($this->person([...self::MANAGEMENT, ...self::SHIFT])))->instructions();
        $shift = (new KanriAssistant($this->person(self::SHIFT)))->instructions();
        $none = (new KanriAssistant($this->person(self::SHIFT, false)))->instructions();

        $this->assertStringContainsString('Programación de Gestión de producción: todos los procesos.', $both);
        $this->assertStringContainsString('Programación del turno: solo ZTEST PROPIO.', $both);
        $this->assertStringContainsString('Lo producido: no tiene permiso.', $both);
        $this->assertStringContainsString('Programación de Gestión de producción: no tiene permiso.', $shift);
        $this->assertStringContainsString('SÍ puede ver lo que la programadora dejó para sus procesos (ZTEST PROPIO)', (new KanriAssistant($this->person([...self::SHIFT, 'productivity.productivity_details.store'])))->instructions());
        $this->assertStringContainsString('Programación del turno: ningún proceso (no tiene procesos asignados).', $none);
    }

    public function test_the_card_asks_which_programming_only_when_the_person_can_see_both(): void
    {
        $user = $this->person([...self::MANAGEMENT, ...self::SHIFT]);
        $answer = $this->programmingCard($user, 'ZTEST PROPIO', 'run-dos');

        $this->assertTrue($answer['ok']);
        $this->assertCount(2, app(AssistantClarificationService::class)->registered('run-dos')['questions'][0]['options']);
    }

    public function test_with_a_single_option_there_is_no_card(): void
    {
        $management = $this->programmingCard($this->person([...self::MANAGEMENT, ...self::SHIFT]), 'ZTEST AJENO', 'run-gestion');
        $shift = $this->programmingCard($this->person(self::SHIFT), 'ZTEST PROPIO', 'run-turno');

        $this->assertSame('single_option', $management['type']);
        $this->assertStringContainsString('solo puede ver «Gestión de producción»', $management['message']);
        $this->assertNull(app(AssistantClarificationService::class)->registered('run-gestion'));

        $this->assertSame('single_option', $shift['type']);
        $this->assertStringContainsString('solo puede ver «Turno»', $shift['message']);
        $this->assertStringContainsString('lo que dejó la programadora', $shift['message']);
    }

    public function test_with_no_option_blessi_says_what_is_missing(): void
    {
        $not_assigned = $this->programmingCard($this->person(self::SHIFT), 'ZTEST AJENO');
        $no_permission = $this->programmingCard($this->person([]), 'ZTEST AJENO');

        $this->assertSame('not_visible', $not_assigned['type']);
        $this->assertStringContainsString('No tienes asignado el proceso ZTEST AJENÓ', $not_assigned['message']);
        $this->assertSame('not_visible', $no_permission['type']);
        $this->assertStringContainsString('No tienes permiso para ver esa información', $no_permission['message']);
    }

    public function test_the_angle_card_loses_what_cannot_be_seen_and_what_depended_on_it(): void
    {
        $user = $this->person([...self::MANAGEMENT, ...self::SHIFT, 'movements.all']);
        $tool = new AskClarification($user, 'run-angulo');

        $answer = json_decode((string) $tool->handle(new ToolRequest(['intro' => 'Dime esto:', 'questions' => [
            ['question' => '¿Qué quieres ver de ZTEST PROPIO?', 'chip' => 'Qué ver', 'process' => 'ZTEST PROPIO', 'default' => 'Trabajo hecho', 'options' => [
                ['label' => 'Programación', 'kind' => 'programacion'], ['label' => 'Dónde está', 'kind' => 'trazabilidad'], ['label' => 'Trabajo hecho', 'kind' => 'producido'],
            ]],
            ['question' => '¿Cuál programación?', 'chip' => 'Cuál', 'process' => 'ZTEST PROPIO', 'default' => 'Turno', 'only_if' => ['question' => 1, 'option' => 'Programación'], 'options' => [
                ['label' => 'Gestión de producción', 'kind' => 'gestion'], ['label' => 'Turno', 'kind' => 'turno'],
            ]],
            ['question' => '¿Con eficiencia?', 'chip' => 'Detalle', 'default' => 'Sí', 'only_if' => ['question' => 1, 'option' => 'Trabajo hecho'], 'options' => [['label' => 'Sí'], ['label' => 'No']]],
        ]])), true);

        $questions = app(AssistantClarificationService::class)->registered('run-angulo')['questions'];

        $this->assertTrue($answer['ok']);
        $this->assertCount(2, $questions, 'la pregunta que dependía de «Trabajo hecho» se va con esa opción');
        $this->assertSame(['Programación', 'Dónde está'], array_column($questions[0]['options'], 'label'));
        $this->assertSame(0, $questions[0]['default'], 'la opción por defecto quitada pasa a la primera que queda');
        $this->assertSame(['question' => 0, 'option' => 0], $questions[1]['only_if']);
        $this->assertSame(1, $questions[1]['default'], 'only_if no cambia la opción por defecto');
    }

    public function test_a_card_whose_options_are_processes_is_not_touched(): void
    {
        $tool = new AskClarification($this->person(self::SHIFT), 'run-destino');

        $answer = json_decode((string) $tool->handle(new ToolRequest(['intro' => 'Dime esto:', 'questions' => [[
            'question' => '¿A cuál proceso lo envío?', 'chip' => 'Proceso', 'default' => 'ZTEST AJENÓ', 'options' => [['label' => 'ZTEST AJENÓ'], ['label' => 'ZTEST PROPIO']],
        ]]])), true);

        $this->assertTrue($answer['ok']);
        $this->assertCount(2, app(AssistantClarificationService::class)->registered('run-destino')['questions'][0]['options']);
    }
}
