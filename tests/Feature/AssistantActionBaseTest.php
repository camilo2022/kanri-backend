<?php

namespace Tests\Feature;

use App\Mcp\McpFailure;
use App\Models\Permission;
use App\Models\User;
use App\Services\AssistantActionService;
use App\Services\AssistantActionTicket;
use App\Services\AssistantChatService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesTransfers;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Base común de las acciones de Blessi para turnos y programación: la ruta con identificador se resuelve y viaja en el ticket, y el
 * proceso asignado se exige al proponer y al confirmar (las rutas de turnos y programación no lo validan).
 */
class AssistantActionBaseTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesTransfers, MakesUsers;

    private User $user;

    private string $conversation_id;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->makeTransfer();

        Permission::firstOrCreate(['name' => 'assistant.chat.write'], ['title' => 'ZTEST ESCRIBIR CON BLESSI', 'description' => 'ZTEST']);
        $this->user = $this->makeUser(['assistant.chat', 'assistant.chat.write']);
        $this->conversation_id = (new AssistantChatService)->startConversation($this->user, 'Crea el turno');
    }

    public function test_the_path_with_an_identifier_is_resolved(): void
    {
        $service = app(AssistantActionService::class);
        $config = config('assistant_chat.write.actions');

        $this->assertSame('/productivity/update/12', $service->pathOf($config['update_shift'], ['id' => 12]));
        $this->assertSame('/productivity/details/schedule/7', $service->pathOf($config['schedule_lots'], ['productivity_id' => 7]));
        $this->assertSame('/productivity/store', $service->pathOf($config['create_shift']));
    }

    public function test_the_productivity_actions_are_declared_but_off_until_their_stage(): void
    {
        $actions = config('assistant_chat.write.actions');

        foreach (['create_shift', 'update_shift', 'delete_shift', 'schedule_lots', 'add_work', 'update_work', 'remove_work'] as $name) {
            $this->assertFalse($actions[$name]['enabled']);
            $this->assertNotContains($name, array_keys(app(AssistantActionService::class)->enabled()));
        }
    }

    public function test_the_ticket_keeps_the_resolved_path_and_the_process_to_check_on_confirm(): void
    {
        $tickets = app(AssistantActionTicket::class);

        $issued = $tickets->issue($this->user, $this->conversation_id, 'update_shift', ['date' => '2026-12-18'], '/productivity/update/12', 5);
        $ticket = $tickets->peek($issued['code'], $this->user);

        $this->assertSame('/productivity/update/12', $ticket['path']);
        $this->assertSame(5, $ticket['process_id']);

        $plain = $tickets->issue($this->user, $this->conversation_id, 'approve_transfer', ['movement_detail_id' => 1]);

        $this->assertArrayNotHasKey('path', $tickets->peek($plain['code'], $this->user));
        $this->assertArrayNotHasKey('process_id', $tickets->peek($plain['code'], $this->user));
    }

    public function test_an_unassigned_process_is_refused_with_the_process_name(): void
    {
        $service = app(AssistantActionService::class);

        try {
            $service->ensureProcessAssigned($this->user, $this->destination_process->id);
            $this->fail('Debió rechazar el proceso no asignado');
        } catch (McpFailure $failure) {
            $this->assertStringContainsString($this->destination_process->name, $failure->payload['message']);
        }

        $this->user->processes()->sync([$this->destination_process->id]);
        $service->ensureProcessAssigned($this->user->fresh(), $this->destination_process->id);

        $this->expectException(McpFailure::class);
        $service->ensureProcessAssigned($this->user, 0);
    }
}
