<?php

namespace Tests\Feature;

use App\Mcp\Support\SchemaCatalog;
use App\Mcp\Support\SqlGate;
use App\Models\Process;
use App\Models\Productivity;
use App\Models\ProductivityDetail;
use App\Models\ProductivityDetailModel;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery\MockInterface;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Las consultas SQL de Blessi y del MCP sobre productividad solo traen los turnos, trabajos y vínculos de los procesos que la persona
 * tiene asignados; sin procesos no se ve nada, una consulta tramposa no se sale del alcance y lo que se ve es lo que muestra la pantalla.
 */
class SqlGateProductivityScopeTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    private Process $other_process;

    private Productivity $other_shift;

    private ProductivityDetail $own_work;

    private ProductivityDetail $other_work;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->makeLot();
        $this->partialMock(SchemaCatalog::class, fn (MockInterface $mock) => $mock->shouldReceive('canRead')->andReturn(true)->shouldReceive('allowedCatalogs')->andReturn(array_map(fn (array $catalog) => $catalog['name'], config('assistant_tables.catalogs'))));

        $this->other_process = $this->make('Process', ['name' => 'ZTEST PROCESO AJENO', 'description' => 'ZTEST', 'settings' => [
            'subprocesses' => false, 'in_technical_sheet' => true, 'in_production_order' => true, 'color' => null,
            'any_workstation' => false, 'reprocesses' => false, 'holding' => false,
        ]]);

        $this->other_shift = new Productivity;
        $this->other_shift->model_type = Process::class;
        $this->other_shift->model_id = $this->other_process->id;
        $this->other_shift->date = '2037-06-16';
        $this->other_shift->start_time = '08:00';
        $this->other_shift->end_time = '17:00';
        $this->other_shift->settings = ['goal_hour' => 100];
        $this->other_shift->save();

        $this->own_work = $this->makeWork();
        $this->other_work = $this->make('ProductivityDetail', [
            'productivity_id' => $this->other_shift->id,
            'model_type' => $this->station::class,
            'model_id' => $this->station->id,
            'production_order_id' => $this->order->id,
            'rule_id' => $this->rule->id,
            'start' => '2037-06-16 08:00:00',
            'settings' => ['scanned_at' => '2037-06-16 08:01:00'],
        ]);

        foreach ([$this->own_work, $this->other_work] as $work) {
            $link = new ProductivityDetailModel;
            $link->productivity_detail_id = $work->id;
            $link->model_type = $this->employee()::class;
            $link->model_id = $this->employee()->id;
            $link->settings = [];
            $link->save();
        }
    }

    private function leader(array $processes): User
    {
        $user = $this->makeUser(['assistant.chat']);
        $user->processes()->sync(array_map(fn (Process $process) => $process->id, $processes));

        return $user->fresh();
    }

    /**
     * @return array<int, int>
     */
    private function ids(User $user, string $sql): array
    {
        $prepared = app(SqlGate::class)->prepare($user, $sql);

        return array_map(fn ($row) => (int) $row->getAttribute('id'), ProductivityDetail::fromQuery($prepared['sql'])->all());
    }

    public function test_shifts_works_and_links_are_only_the_ones_of_the_assigned_processes(): void
    {
        $user = $this->leader([$this->process]);
        $shifts = 'SELECT id FROM productivity WHERE id IN ('.$this->shift->id.', '.$this->other_shift->id.')';
        $works = 'SELECT id FROM productivity_details WHERE id IN ('.$this->own_work->id.', '.$this->other_work->id.')';
        $links = 'SELECT productivity_detail_id AS id FROM productivity_detail_models WHERE productivity_detail_id IN ('.$this->own_work->id.', '.$this->other_work->id.')';

        $this->assertSame([$this->shift->id], $this->ids($user, $shifts));
        $this->assertSame([$this->own_work->id], $this->ids($user, $works));
        $this->assertSame([$this->own_work->id], $this->ids($user, $links));

        $both = $this->leader([$this->process, $this->other_process]);

        $this->assertEqualsCanonicalizing([$this->shift->id, $this->other_shift->id], $this->ids($both, $shifts));
        $this->assertEqualsCanonicalizing([$this->own_work->id, $this->other_work->id], $this->ids($both, $works));
    }

    public function test_a_person_without_processes_sees_nothing(): void
    {
        $none = $this->leader([]);

        foreach (['productivity', 'productivity_details', 'productivity_detail_models'] as $table) {
            $this->assertSame([0], $this->ids($none, "SELECT COUNT(*) AS id FROM {$table}"), $table);
        }
    }

    public function test_a_tricky_query_does_not_leave_the_scope(): void
    {
        $user = $this->leader([$this->process]);
        $shift_tricks = [
            'SELECT id FROM productivity WHERE 1 = 1 OR id > 0',
            'SELECT id FROM productivity UNION SELECT id FROM productivity',
            'SELECT x.id FROM (SELECT id FROM productivity) x',
        ];
        $work_tricks = [
            'SELECT id FROM productivity_details WHERE productivity_id IN (SELECT id FROM productivity) OR id > 0',
            'SELECT d.id FROM productivity_details d JOIN productivity p ON p.id = d.productivity_id OR 1 = 1',
        ];

        foreach ($shift_tricks as $sql) {
            $this->assertNotContains($this->other_shift->id, $this->ids($user, $sql), $sql);
        }

        foreach ($work_tricks as $sql) {
            $this->assertNotContains($this->other_work->id, $this->ids($user, $sql), $sql);
        }
    }

    public function test_what_the_query_shows_is_what_the_screen_shows(): void
    {
        $user = $this->leader([$this->process]);
        $reader = $this->makeUser(['productivity.find', 'productivity.productivity_details.all']);
        $reader->processes()->sync([$this->process->id]);

        $screen = collect($this->actingAs($reader, 'sanctum')->getJson('/api/productivity/details/all/'.$this->shift->id)->assertSuccessful()->json('data.productivity_details'))->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $query = $this->ids($user, 'SELECT id FROM productivity_details WHERE productivity_id = '.$this->shift->id);
        sort($query);

        $this->assertSame($screen, $query);
        $this->assertSame([], $this->ids($user, 'SELECT id FROM productivity_details WHERE productivity_id = '.$this->other_shift->id));
    }
}
