<?php

namespace Tests\Feature;

use App\Mcp\Support\SchemaCatalog;
use App\Mcp\Support\SqlGate;
use App\Models\Process;
use App\Models\ProductivityDetail;
use App\Models\ProductivityDetailModel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery\MockInterface;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Las consultas de la guía de turnos del líder (turnos de un proceso, trabajos del turno, lo que falta por programar y el avance por
 * puesto) traen lo mismo que la pantalla de productividad. Sin API: se ejecuta el SQL de la guía con los datos del lote de prueba.
 */
class AssistantShiftGuideTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    private const DAY = '2037-06-16';

    private ProductivityDetail $scheduled;

    private ProductivityDetail $started;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeLot();
        $this->partialMock(SchemaCatalog::class, fn (MockInterface $mock) => $mock->shouldReceive('canRead')->andReturn(true)->shouldReceive('allowedCatalogs')->andReturn(array_map(fn (array $catalog) => $catalog['name'], config('assistant_tables.catalogs'))));

        $this->scheduled = $this->make('ProductivityDetail', [
            'productivity_id' => $this->shift->id,
            'model_type' => $this->station::class,
            'model_id' => $this->station->id,
            'production_order_id' => $this->order->id,
            'rule_id' => $this->rule->id,
            'start' => self::DAY.' 09:00:00',
            'settings' => ['scheduled' => ['start' => self::DAY.' 09:00:00', 'end' => self::DAY.' 10:30:00', 'minutes' => 90, 'units' => 60]],
        ]);

        $employee = $this->employee();
        $link = new ProductivityDetailModel;
        $link->productivity_detail_id = $this->scheduled->id;
        $link->model_type = $employee::class;
        $link->model_id = $employee->id;
        $link->settings = [];
        $link->save();

        $this->started = $this->makeWork(['scheduled' => ['start' => self::DAY.' 08:00:00', 'end' => self::DAY.' 09:00:00', 'minutes' => 60, 'units' => 40]]);
        $this->makeProduced($this->started, $this->received, 25);

        $this->make('ProductionOrderDetail', [
            'production_order_id' => $this->order->id,
            'model_type' => Process::class,
            'model_id' => $this->process->id,
            'destination' => null,
            'settings' => ['date' => self::DAY],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function templates(): array
    {
        $text = file_get_contents(resource_path('assistant/guias/turnos.md'));
        preg_match_all('/^### (\w+)[^\n]*\n.*?```sql\n(.*?)```/ms', $text, $matches, PREG_SET_ORDER);

        return collect($matches)->mapWithKeys(fn (array $match) => [$match[1] => $match[2]])->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function guide(string $name, string $day = self::DAY): array
    {
        $sql = str_replace(['[NOMBRE_PROCESO]', '[FECHA]', '[DESDE]', '[HASTA]'], [$this->process->name, $day, $day, $day], $this->templates()[$name]);

        $leader = $this->makeUser(['assistant.chat']);
        $leader->processes()->sync([$this->process->id]);
        $prepared = app(SqlGate::class)->prepare($leader, $sql);

        return ProductivityDetail::fromQuery($prepared['sql'])->map(fn ($row) => $row->getAttributes())->all();
    }

    public function test_la_guia_trae_las_cuatro_consultas(): void
    {
        $this->assertSame(['turnos_proceso', 'trabajos_turno', 'falta_programar_turno', 'avance_puestos_turno'], array_keys($this->templates()));
    }

    public function test_los_turnos_del_proceso_cuentan_sus_trabajos_y_los_iniciados(): void
    {
        $rows = $this->guide('turnos_proceso');

        $this->assertCount(1, $rows);
        $this->assertSame('08:00', $rows[0]['Inicio']);
        $this->assertSame('17:00', $rows[0]['Fin']);
        $this->assertEquals(300, $rows[0]['Meta por hora']);
        $this->assertEquals(2, $rows[0]['Trabajos']);
        $this->assertEquals(1, $rows[0]['Iniciados']);
        $this->assertSame([], $this->guide('turnos_proceso', '2037-06-17'));
    }

    public function test_un_turno_desactivado_no_aparece(): void
    {
        $this->shift->delete();

        $this->assertSame([], $this->guide('turnos_proceso'));
    }

    public function test_los_trabajos_del_turno_traen_estado_hora_unidades_y_personas(): void
    {
        $rows = collect($this->guide('trabajos_turno'))->keyBy('Estado');

        $this->assertCount(2, $rows);
        $this->assertSame('09:00', $rows['Programado']['Inicio']);
        $this->assertSame('10:30', $rows['Programado']['Fin']);
        $this->assertEquals(60, $rows['Programado']['Unidades programadas']);
        $this->assertNotEmpty($rows['Programado']['Personas']);
        $this->assertSame($this->station->name, $rows['Programado']['Puesto']);
        $this->assertEquals(40, $rows['En curso']['Unidades programadas']);
        $this->assertStringEndsWith('-A', $rows['Programado']['Referencia']);
    }

    public function test_lo_que_falta_programar_son_los_lotes_de_la_programadora_sin_trabajo_en_el_turno(): void
    {
        $this->assertSame([], $this->guide('falta_programar_turno'));

        ProductivityDetail::query()->where('productivity_id', $this->shift->id)->get()->each->delete();

        $rows = $this->guide('falta_programar_turno');

        $this->assertCount(1, $rows);
        $this->assertEquals(100, $rows[0]['Unidades del lote']);
        $this->assertSame([], $this->guide('falta_programar_turno', '2037-06-17'));
    }

    public function test_el_avance_del_puesto_suma_programado_y_producido_sin_duplicar(): void
    {
        $rows = $this->guide('avance_puestos_turno');

        $this->assertCount(1, $rows);
        $this->assertSame($this->station->name, $rows[0]['Puesto']);
        $this->assertEquals(2, $rows[0]['Trabajos']);
        $this->assertEquals(100, $rows[0]['Unidades programadas']);
        $this->assertEquals(25, $rows[0]['Producido']);
    }
}
