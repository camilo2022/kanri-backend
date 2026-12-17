<?php

namespace Tests\Feature;

use App\Mcp\McpFailure;
use App\Mcp\Support\SchemaCatalog;
use App\Mcp\Support\SqlGate;
use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\Process;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery\MockInterface;
use Tests\Support\MakesPeople;
use Tests\Support\MakesTransfers;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Las consultas SQL de Blessi y del MCP sobre movimientos solo traen lo de los procesos que la persona tiene asignados (más el otro extremo
 * de un traslado que toca a los suyos). Sin procesos no se ve nada, y una consulta tramposa no se sale del alcance.
 */
class SqlGateMovementScopeTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesTransfers, MakesUsers;

    private Process $third_process;

    private Movement $origin;

    private Movement $destination;

    private Movement $third;

    private MovementDetail $third_detail;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->makeTransfer();
        $this->partialMock(SchemaCatalog::class, fn (MockInterface $mock) => $mock->shouldReceive('canRead')->andReturn(true)->shouldReceive('allowedCatalogs')->andReturn(array_map(fn (array $catalog) => $catalog['name'], config('assistant_tables.catalogs'))));

        $this->origin = Movement::query()->where('model_id', $this->origin_process->id)->where('model_type', Process::class)->where('production_order_detail_id', $this->curve->id)->firstOrFail();
        $this->destination = Movement::query()->where('model_id', $this->destination_process->id)->where('model_type', Process::class)->where('production_order_detail_id', $this->curve->id)->firstOrFail();

        $this->third_process = $this->make('Process', ['name' => 'ZTEST PROCESO TERCERO', 'description' => 'ZTEST', 'settings' => [
            'subprocesses' => false, 'in_technical_sheet' => true, 'in_production_order' => true, 'color' => null,
            'any_workstation' => false, 'reprocesses' => false, 'holding' => false,
        ]]);
        $this->third = $this->make('Movement', ['model_type' => Process::class, 'model_id' => $this->third_process->id, 'production_order_detail_id' => $this->curve->id]);
        $this->third_detail = $this->make('MovementDetail', ['movement_id' => $this->third->id, 'status' => MovementDetail::APPROVED]);
        $this->make('MovementDetailQuantity', ['movement_detail_id' => $this->third_detail->id, 'size_id' => $this->sizes[1]->id, 'quantity' => 99]);
    }

    private function leader(array $processes): User
    {
        $user = $this->makeUser(['assistant.chat']);
        $user->processes()->sync(array_map(fn (Process $process) => $process->id, $processes));

        return $user->fresh();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rows(User $user, string $sql): array
    {
        $prepared = app(SqlGate::class)->prepare($user, $sql);

        return Movement::fromQuery($prepared['sql'])->map(fn ($row) => $row->getAttributes())->all();
    }

    private function ids(User $user, string $sql): array
    {
        return array_map('intval', array_column($this->rows($user, $sql), 'id'));
    }

    public function test_movements_are_the_ones_of_the_assigned_processes_plus_the_other_end_of_their_transfers(): void
    {
        $sql = 'SELECT id FROM movements WHERE production_order_detail_id = '.$this->curve->id;

        $destination_user = $this->ids($this->leader([$this->destination_process]), $sql);

        $this->assertEqualsCanonicalizing([$this->destination->id, $this->origin->id], $destination_user);
        $this->assertNotContains($this->third->id, $destination_user);
        $this->assertSame([$this->third->id], $this->ids($this->leader([$this->third_process]), $sql));
        $this->assertEqualsCanonicalizing([$this->destination->id, $this->origin->id, $this->third->id], $this->ids($this->leader([$this->destination_process, $this->third_process]), $sql));
    }

    public function test_the_details_and_their_quantities_follow_the_same_scope(): void
    {
        $destination_user = $this->leader([$this->destination_process]);
        $third_user = $this->leader([$this->third_process]);
        $details = 'SELECT id FROM movement_details WHERE id IN ('.$this->transfer->id.', '.$this->third_detail->id.')';
        $quantities = fn (MovementDetail $detail) => 'SELECT COUNT(*) AS id FROM movement_detail_quantities WHERE movement_detail_id = '.$detail->id;

        $this->assertSame([$this->transfer->id], $this->ids($destination_user, $details));
        $this->assertSame([$this->third_detail->id], $this->ids($third_user, $details));
        $this->assertSame([3], $this->ids($destination_user, $quantities($this->transfer)));
        $this->assertSame([0], $this->ids($destination_user, $quantities($this->third_detail)));
        $this->assertSame([0], $this->ids($third_user, $quantities($this->transfer)));
    }

    public function test_a_person_without_processes_sees_nothing(): void
    {
        $none = $this->leader([]);

        foreach (['movements', 'movement_details', 'movement_detail_quantities', 'movement_detail_redistributions'] as $table) {
            $this->assertSame([0], $this->ids($none, "SELECT COUNT(*) AS id FROM {$table}"), $table);
        }
    }

    public function test_a_tricky_query_does_not_leave_the_scope(): void
    {
        $user = $this->leader([$this->destination_process]);
        $tricks = [
            'SELECT id FROM movements WHERE 1 = 1 OR id > 0',
            'SELECT id FROM movements WHERE id IN (SELECT id FROM movements) OR id = '.$this->third->id,
            'SELECT id FROM movements UNION SELECT id FROM movements',
            'SELECT m.id FROM movements m JOIN movements n ON n.id = m.id',
            'SELECT x.id FROM (SELECT id FROM movements) x',
            "SELECT id FROM movements WHERE 'FROM `movements`' = 'FROM `movements`'",
            'SELECT id FROM movements WHERE EXISTS (SELECT 1 FROM movement_details d WHERE d.movement_id = movements.id OR 1 = 1)',
        ];

        foreach ($tricks as $sql) {
            $this->assertNotContains($this->third->id, $this->ids($user, $sql), $sql);
        }
    }

    public function test_the_scope_is_checked_so_a_table_without_its_condition_is_refused(): void
    {
        config(['assistant_tables.row_scope.movements' => '']);

        $this->expectException(McpFailure::class);
        $this->rows($this->leader([$this->destination_process]), 'SELECT id FROM movements');
    }

    public function test_the_traceability_guides_give_the_same_as_without_the_scope_for_the_assigned_processes(): void
    {
        $received = $this->make('MovementDetail', ['movement_id' => $this->destination->id, 'model_type' => Movement::class, 'model_id' => $this->origin->id, 'status' => MovementDetail::APPROVED]);
        $this->make('MovementDetailQuantity', ['movement_detail_id' => $received->id, 'size_id' => $this->sizes[1]->id, 'quantity' => 30]);

        preg_match_all('/```sql\n(.*?)```/s', file_get_contents(resource_path('assistant/guias/trazabilidad.md')), $blocks);
        $user = $this->leader([$this->origin_process, $this->destination_process]);
        $checked = 0;

        foreach ([0, 3] as $index) {
            $sql = str_replace(
                ['[PROCESO_ID]', '[NOMBRE_PROCESO]', '[DESDE]', '[HASTA]', '[REFERENCIA]', '[CORTE]', '[PROCESOS_DE_LA_PERSONA]'],
                [$this->destination_process->id, 'destino', now()->toDateString(), now()->toDateString(), 'ZTX', 'A', $this->origin_process->name],
                $blocks[1][$index]
            );

            $plain = Movement::fromQuery($sql)->map(fn ($row) => $row->getAttributes())->all();
            $scoped = $this->rows($user, $sql);

            $this->assertEquals($plain, $scoped, "guía de trazabilidad {$index}");
            $checked += count($scoped);
        }

        $this->assertGreaterThan(0, $checked);
    }
}
