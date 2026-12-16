<?php

namespace Tests\Feature;

use App\Ai\Tools\QueryData;
use App\Mcp\Support\SqlRunner;
use App\Models\User;
use App\Services\AssistantTableService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Ai\Tools\Request;
use Mockery\MockInterface;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * query_data pasa a tabla por su cuenta cuando el resultado trae más filas que un listado en texto. No llama a la API ni a SQL real.
 */
class AssistantQueryPromotionTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private User $user;

    private string $run_id;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->makeUser(['assistant.chat']);
        $this->run_id = 'prueba-'.uniqid();
    }

    protected function tearDown(): void
    {
        Cache::forget('ai_run_tables:'.$this->run_id);

        parent::tearDown();
    }

    private function rows(int $count): array
    {
        return array_map(fn (int $number) => ['lote' => "BL{$number}-A", 'unidades' => $number], range(1, $count));
    }

    private function outcome(int $count, bool $truncated = false): array
    {
        return ['ok' => true, 'row_count' => $count, 'truncated' => $truncated, 'rows' => $this->rows($count)];
    }

    private function mockTable(int $rows, bool $truncated = false): void
    {
        $this->partialMock(AssistantTableService::class, function (MockInterface $mock) use ($rows, $truncated) {
            $mock->shouldReceive('publish')->andReturnUsing(function ($user, $run_id, $sql, $title, $include_deleted = false, $layout = []) use ($rows, $truncated, $mock) {
                $mock->register($run_id, ['token' => 'tabla-falsa', 'title' => $title, 'sql' => $sql, 'include_deleted' => false, 'groups' => $layout['groups'] ?? [], 'merge' => $layout['merge'] ?? [], 'filters' => $layout['filters'] ?? [], 'row_count' => $rows, 'truncated' => $truncated]);

                return ['token' => 'tabla-falsa', 'columns' => ['lote', 'unidades'], 'row_count' => $rows, 'truncated' => $truncated];
            });
            $mock->shouldReceive('sample')->andReturn([['BL1-A', 1]]);
        });
    }

    private function ask(array $arguments = []): array
    {
        $tool = new QueryData($this->user, $this->run_id);

        return json_decode((string) $tool->handle(new Request($arguments + ['sql' => 'select lote from x'])), true);
    }

    public function test_hasta_el_maximo_de_filas_responde_con_las_filas_y_sin_tabla(): void
    {
        $limits = [];
        $this->mock(SqlRunner::class, function (MockInterface $mock) use (&$limits) {
            $mock->shouldReceive('run')->once()->andReturnUsing(function ($user, $sql, $max_rows) use (&$limits) {
                $limits[] = $max_rows;

                return $this->outcome(10);
            });
        });

        $answer = $this->ask();

        $this->assertSame(10, $answer['row_count']);
        $this->assertCount(10, $answer['rows']);
        $this->assertSame([11], $limits, 'solo trae una fila más del máximo para detectar la promoción');
        $this->assertSame([], app(AssistantTableService::class)->registered($this->run_id));
    }

    public function test_con_una_fila_mas_del_maximo_se_vuelve_tabla_y_claude_no_recibe_las_filas(): void
    {
        $this->mock(SqlRunner::class, fn (MockInterface $mock) => $mock->shouldReceive('run')->once()->andReturn($this->outcome(11, true)));
        $this->mockTable(46);

        $answer = $this->ask(['title' => 'Lotes en lavandería hoy']);

        $this->assertTrue($answer['ok']);
        $this->assertSame(46, $answer['row_count']);
        $this->assertArrayNotHasKey('rows', $answer);
        $this->assertSame(['lote', 'unidades'], $answer['columns']);
        $this->assertStringContainsString('ya está en pantalla con 46 filas', $answer['message']);
        $this->assertStringContainsString('SUM y COUNT', $answer['message']);

        $registered = app(AssistantTableService::class)->registered($this->run_id);
        $this->assertCount(1, $registered);
        $this->assertSame('Lotes en lavandería hoy', $registered[0]['title']);
    }

    public function test_la_promocion_conserva_los_grupos_la_combinacion_y_los_filtros(): void
    {
        $this->mock(SqlRunner::class, fn (MockInterface $mock) => $mock->shouldReceive('run')->once()->andReturn($this->outcome(11, true)));
        $this->mockTable(30);

        $this->ask([
            'groups' => [['title' => 'Proceso', 'columns' => ['De', 'A']]],
            'merge' => ['Referencia'],
            'filters' => ['Destino'],
        ]);

        $saved = app(AssistantTableService::class)->registered($this->run_id)[0];

        $this->assertSame([['title' => 'Proceso', 'columns' => ['De', 'A']]], $saved['groups']);
        $this->assertSame(['Referencia'], $saved['merge']);
        $this->assertSame(['Destino'], $saved['filters']);
    }

    public function test_sin_titulo_usa_uno_generico(): void
    {
        $this->mock(SqlRunner::class, fn (MockInterface $mock) => $mock->shouldReceive('run')->once()->andReturn($this->outcome(11, true)));
        $this->mockTable(12);

        $this->ask();

        $this->assertSame('Resultado de la consulta', app(AssistantTableService::class)->registered($this->run_id)[0]['title']);
    }

    public function test_si_la_tabla_se_corta_se_avisa_que_el_total_sale_de_otra_consulta(): void
    {
        $this->mock(SqlRunner::class, fn (MockInterface $mock) => $mock->shouldReceive('run')->once()->andReturn($this->outcome(11, true)));
        $this->mockTable(5000, true);

        $answer = $this->ask();

        $this->assertTrue($answer['truncated']);
        $this->assertStringContainsString('se cortó', $answer['message']);
        $this->assertStringContainsString('COUNT(*)', $answer['message']);
    }

    public function test_only_for_me_trae_hasta_el_tope_de_claude_y_no_crea_tabla(): void
    {
        $limits = [];
        $this->mock(SqlRunner::class, function (MockInterface $mock) use (&$limits) {
            $mock->shouldReceive('run')->once()->andReturnUsing(function ($user, $sql, $max_rows) use (&$limits) {
                $limits[] = $max_rows.'|'.$sql;

                return $this->outcome(50, true);
            });
        });

        $answer = $this->ask(['only_for_me' => true, 'sql' => 'select lote from x limit 50']);

        $this->assertSame([config('assistant_chat.max_rows').'|select lote from x limit 50'], $limits, 'conserva su tope de 50 y su SQL');
        $this->assertCount(50, $answer['rows']);
        $this->assertStringContainsString('Nunca digas ni calcules un total', $answer['message']);
        $this->assertSame([], app(AssistantTableService::class)->registered($this->run_id));
    }

    public function test_con_el_limite_de_tablas_cumplido_no_promueve_y_devuelve_las_filas(): void
    {
        $service = app(AssistantTableService::class);

        foreach (range(1, config('assistant_chat.table_max_per_answer')) as $number) {
            $service->register($this->run_id, ['token' => "t{$number}", 'title' => 'x', 'sql' => 'select 1', 'include_deleted' => false, 'groups' => [], 'row_count' => 20, 'truncated' => false]);
        }

        $this->mock(SqlRunner::class, fn (MockInterface $mock) => $mock->shouldReceive('run')->twice()->andReturn($this->outcome(11, true), $this->outcome(50, true)));

        $answer = $this->ask();

        $this->assertCount(50, $answer['rows']);
        $this->assertCount(config('assistant_chat.table_max_per_answer'), $service->registered($this->run_id));
    }

    public function test_una_consulta_sin_filas_no_crea_tabla(): void
    {
        $this->mock(SqlRunner::class, fn (MockInterface $mock) => $mock->shouldReceive('run')->once()->andReturn($this->outcome(0)));

        $answer = $this->ask();

        $this->assertSame(0, $answer['row_count']);
        $this->assertSame([], app(AssistantTableService::class)->registered($this->run_id));
    }

    public function test_las_instrucciones_y_las_guias_ya_no_piden_listar_hasta_diez_en_el_texto(): void
    {
        foreach (['trazabilidad', 'programacion', 'productividad'] as $guide) {
            $this->assertStringNotContainsString('dime si quieres verlos todos', file_get_contents(resource_path("assistant/guias/{$guide}.md")));
        }

        $tool = (string) (new QueryData($this->user, $this->run_id))->description();

        $this->assertStringContainsString('only_for_me', $tool);
        $this->assertStringContainsString('SUM y COUNT', $tool);
    }
}
