<?php

namespace Tests\Feature;

use App\Mcp\McpFailure;
use App\Mcp\Support\SqlGate;
use App\Models\Productivity;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Un catálogo que la persona no puede leer no se confunde con «no hay datos»: la consulta que lo nombra responde que falta el permiso.
 * Quien trabaja productividad ve los nombres de los procesos y de los puestos (los permisos de la pantalla), así que las guías de turnos le
 * sirven con sus permisos reales, sin mocks.
 */
class SqlGateCatalogPermissionTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->makeLot();
        $this->shift->date = '2037-06-16';
        $this->shift->save();
        $this->makeWork();
    }

    private function leader(array $permissions): User
    {
        $user = $this->makeUser($permissions);
        $user->processes()->sync([$this->process->id]);

        return $user->fresh();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rows(User $user, string $sql): array
    {
        $prepared = app(SqlGate::class)->prepare($user, $sql);

        return Productivity::fromQuery($prepared['sql'])->map(fn ($row) => $row->getAttributes())->all();
    }

    private function guide(string $name, User $user): array
    {
        preg_match_all('/^### (\w+)[^\n]*\n.*?```sql\n(.*?)```/ms', file_get_contents(resource_path('assistant/guias/turnos.md')), $matches, PREG_SET_ORDER);
        $sql = collect($matches)->mapWithKeys(fn (array $match) => [$match[1] => $match[2]])[$name];

        return $this->rows($user, str_replace(['[NOMBRE_PROCESO]', '[FECHA]', '[DESDE]', '[HASTA]'], [$this->process->name, '2037-06-16', '2037-06-16', '2037-06-16'], $sql));
    }

    public function test_a_catalog_without_permission_answers_the_missing_permission_instead_of_empty(): void
    {
        $user = $this->leader(['productivity.find', 'productivity.productivity_details.all']);

        foreach ([
            "SELECT p.name FROM subitems p JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'",
            'SELECT p.name FROM subitems p WHERE p.item_id = 24',
            "SELECT p.name FROM subitems p JOIN items ip ON ip.id = p.item_id AND ip.name = 'Marcas'",
        ] as $sql) {
            try {
                $this->rows($user, $sql);
                $this->fail('Debió responder que falta el permiso: '.$sql);
            } catch (McpFailure $failure) {
                $this->assertSame('permission', $failure->payload['type']);
                $this->assertStringContainsString('No tienes permiso para ver', $failure->payload['message']);
                $this->assertStringContainsString('Pídeselo a un administrador', $failure->payload['message']);
            }
        }

        try {
            $this->rows($user, "SELECT p.name FROM subitems p JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'");
        } catch (McpFailure $failure) {
            $this->assertStringContainsString('Procesos', $failure->payload['message']);
            $this->assertContains('productivity.all', $failure->payload['permission']);
        }
    }

    public function test_a_query_that_names_no_catalog_is_not_affected(): void
    {
        $user = $this->leader(['productivity.find', 'productivity.productivity_details.all']);

        $this->assertIsArray($this->rows($user, 'SELECT p.id FROM subitems p WHERE p.id = 1'));
    }

    public function test_the_productivity_permissions_open_the_process_and_station_names(): void
    {
        $by_all = $this->leader(['productivity.all']);
        $by_find = $this->leader(['productivity.find', 'productivity.productivity_details.all']);

        $this->assertNotEmpty($this->rows($by_all, "SELECT p.name FROM subitems p JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'"));
        $this->assertNotEmpty($this->rows($by_find, "SELECT p.name FROM subitems p JOIN items ip ON ip.id = p.item_id AND ip.name = 'Subprocesos'"));
        $this->assertNotEmpty($this->rows($this->leader(['productivity.store', 'productivity.productivity_details.store']), "SELECT p.name FROM subitems p JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'"));
    }

    public function test_a_leader_with_the_productivity_permissions_sees_the_shifts_of_his_process(): void
    {
        $leader = $this->leader(['productivity.all', 'productivity.find', 'productivity.productivity_details.all']);

        $rows = $this->guide('turnos_proceso', $leader);

        $this->assertCount(1, $rows);
        $this->assertSame($this->process->name, $rows[0]['Proceso']);
        $this->assertSame('08:00', $rows[0]['Inicio']);
        $this->assertEquals(1, $rows[0]['Trabajos']);

    }
}
