<?php

namespace Tests\Feature;

use App\Assistant\Agents\KanriAssistant;
use App\Mcp\Support\SchemaCatalog;
use App\Mcp\Support\SqlGate;
use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\Process;
use App\Models\Product;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery\MockInterface;
use Tests\Support\MakesPeople;
use Tests\Support\MakesTransfers;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Las consultas de la guía de trazabilidad (lo que hay ahora, lo que está pendiente por aceptar, dónde está un lote) traen los mismos
 * movimientos que la pantalla de movimientos, incluido el destino STARA con producto propio. Sin API: se ejecuta el SQL de la guía
 * con las ids del lote de prueba.
 */
class AssistantTraceGuideTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesTransfers, MakesUsers;

    private Product $stara_product;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->makeTransfer();

        $nacional = Movement::query()->where('production_order_detail_id', $this->curve->id)->where('model_id', $this->destination_process->id)->firstOrFail();
        $stara_origin_movement = null;

        $this->stara_product = $this->make('Product', ['code' => 'ZTSD'.random_int(100, 999), 'trademark_id' => $this->curve->model->trademark_id, 'subcategory_id' => $this->curve->model->subcategory_id]);
        $stara_detail = $this->make('ProductionOrderDetail', ['production_order_id' => $this->curve->production_order_id, 'model_type' => Product::class, 'model_id' => $this->stara_product->id, 'destination' => 'STARA']);
        $stara_origin_movement = $this->make('Movement', ['model_type' => Process::class, 'model_id' => $this->origin_process->id, 'production_order_detail_id' => $stara_detail->id]);
        $stara_movement = $this->make('Movement', ['model_type' => Process::class, 'model_id' => $this->destination_process->id, 'production_order_detail_id' => $stara_detail->id]);
        $received = $this->make('MovementDetail', ['movement_id' => $stara_movement->id, 'model_type' => Movement::class, 'model_id' => $stara_origin_movement->id, 'status' => MovementDetail::APPROVED]);
        $this->make('MovementDetailQuantity', ['movement_detail_id' => $received->id, 'size_id' => $this->sizes[1]->id, 'quantity' => 30]);

        $this->assertNotNull($nacional);
    }

    /**
     * @return array<int, string>
     */
    private function templates(): array
    {
        preg_match_all('/```sql\n(.*?)```/s', file_get_contents(resource_path('assistant/guias/trazabilidad.md')), $matches);

        return $matches[1];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function guide(int $template, string $reference = 'ZTX'): array
    {
        $sql = str_replace(
            ['[PROCESO_ID]', '[NOMBRE_PROCESO]', '[DESDE]', '[HASTA]', '[REFERENCIA]', '[CORTE]', '[PROCESOS_DE_LA_PERSONA]'],
            [$this->destination_process->id, 'destino', now()->toDateString(), now()->toDateString(), $reference, 'A', $this->origin_process->name],
            $this->templates()[$template]
        );

        return Movement::fromQuery($sql)->map(fn ($row) => $row->getAttributes())->all();
    }

    public function test_lo_que_hay_ahora_trae_el_lote_stara_con_el_codigo_stara_como_referencia(): void
    {
        $rows = $this->guide(0);

        $this->assertCount(1, $rows, 'el traslado nacional solo está pendiente de aceptar: no cuenta como lo que hay ahora');
        $this->assertSame('STARA', $rows[0]['Destino']);
        $this->assertSame($this->stara_product->code.'-A', $rows[0]['Referencia']);
        $this->assertArrayNotHasKey('Referencia Stara', $rows[0]);
        $this->assertEquals(30, $rows[0]['Llegaron']);
        $this->assertEquals(0, $rows[0]['Salieron']);
        $this->assertEquals(30, $rows[0]['Inventario en destino']);
    }

    public function test_los_totales_cuentan_lotes_distintos_y_unidades(): void
    {
        $total = $this->guide(1)[0];
        $on_the_way = $this->guide(2)[0];

        $this->assertEquals(1, $total['lotes']);
        $this->assertEquals(30, $total['unidades']);
        $this->assertEquals(1, $on_the_way['lotes']);
        $this->assertEquals(35, $on_the_way['unidades']);
    }

    public function test_lo_que_hay_mas_lo_que_viene_en_camino_es_lo_que_cuenta_la_pantalla(): void
    {
        $screen = Movement::query()->where('model_type', Process::class)->where('model_id', $this->destination_process->id)->withStock()->count();
        $now = count($this->guide(0));
        $on_the_way = count($this->guide(3));

        $this->assertSame(2, $screen);
        $this->assertSame($screen, $now + $on_the_way);
    }

    public function test_el_destino_nacional_en_camino_lleva_el_codigo_del_padre(): void
    {
        $rows = $this->guide(3);

        $this->assertCount(1, $rows);
        $this->assertSame('NACIONAL', $rows[0]['Destino']);
        $this->assertSame($this->curve->model->code.'-A', $rows[0]['Referencia']);
        $this->assertEquals(35, $rows[0]['Unidades pendientes']);
    }

    public function test_los_traslados_pendientes_sin_proceso_traen_de_y_a(): void
    {
        $rows = collect($this->guide(4))->where('Referencia', $this->curve->model->code.'-A')->values();

        $this->assertCount(1, $rows);
        $this->assertSame($this->origin_process->name, $rows[0]['De']);
        $this->assertSame($this->destination_process->name, $rows[0]['A']);
        $this->assertEquals(35, $rows[0]['Unidades pendientes']);
    }

    public function test_los_traslados_pendientes_que_envian_mis_procesos_traen_el_id_para_cancelar(): void
    {
        $rows = collect($this->guide(5, $this->curve->model->code))->values();

        $this->assertCount(1, $rows);
        $this->assertSame($this->origin_process->name, $rows[0]['De']);
        $this->assertEquals(35, $rows[0]['Unidades pendientes']);
        $this->assertEquals($this->transfer->id, $rows[0]['movement_detail_id']);
    }

    public function test_a_que_procesos_puede_enviar_un_proceso_trae_los_siguientes_y_los_anteriores(): void
    {
        $sql = str_replace('[PROCESO_ID]', (string) $this->origin_process->id, $this->templates()[7]);
        $rows = collect(Movement::fromQuery($sql)->map(fn ($row) => $row->getAttributes())->all());

        $this->assertSame([$this->destination_process->name], $rows->pluck('Proceso')->all());
        $this->assertEquals($this->destination_process->id, $rows[0]['process_id']);
    }

    public function test_donde_puede_enviar_la_persona_un_lote_trae_el_movimiento_con_inventario(): void
    {
        $rows = $this->guide(6, $this->curve->model->code);

        $this->assertSame([], $rows, 'el origen no ha recibido nada aprobado: no hay inventario que enviar');
    }

    public function test_a_que_referencia_puede_pasar_unidades_trae_el_lote_y_destino_para_reasignar(): void
    {
        $rows = $this->guide(8, $this->curve->model->code);

        $this->assertCount(1, $rows);
        $this->assertSame($this->curve->model->code.'-A', $rows[0]['Referencia']);
        $this->assertSame('NACIONAL', $rows[0]['Destino']);
        $this->assertEquals($this->curve->id, $rows[0]['destination_detail_id']);
    }

    public function test_donde_esta_un_lote_se_encuentra_por_la_referencia_stara_o_por_la_del_padre(): void
    {
        $by_stara = $this->guide(10, $this->stara_product->code);
        $by_parent = $this->guide(10, $this->curve->model->code);

        $this->assertNotEmpty($by_stara);
        $this->assertSame(['STARA'], array_values(array_unique(array_column($by_stara, 'Destino'))));
        $this->assertEqualsCanonicalizing(['NACIONAL', 'STARA'], array_values(array_unique(array_column($by_parent, 'Destino'))));
    }

    public function test_todas_las_plantillas_de_las_guias_pasan_por_sqlgate(): void
    {
        $this->partialMock(SchemaCatalog::class, fn (MockInterface $mock) => $mock->shouldReceive('canRead')->andReturn(true)->shouldReceive('allowedCatalogs')->andReturn(array_map(fn (array $catalog) => $catalog['name'], config('assistant_tables.catalogs'))));
        $user = $this->makeUser(['assistant.chat']);
        $gate = app(SqlGate::class);
        $count = 0;

        foreach (['trazabilidad', 'programacion', 'productividad', 'producto', 'turnos'] as $guide) {
            preg_match_all('/```sql
(.*?)```/s', file_get_contents(resource_path("assistant/guias/{$guide}.md")), $blocks);

            foreach ($blocks[1] as $index => $sql) {
                $sql = str_replace(['[PROCESO_ID]', '[PUESTO_ID]', '[NOMBRE_PROCESO]', '[FECHA]', '[DESDE]', '[HASTA]', '[REFERENCIA]', '[CORTE]', '[TEXTO]'], ['1', '1', 'proceso', '2026-12-15', '2026-12-14', '2026-12-15', 'ABC', 'A', 'ABC'], $sql);

                $prepared = $gate->prepare($user, $sql);
                $this->assertNotSame('', $prepared['sql'], "{$guide} plantilla {$index}");
                $count++;
            }
        }

        preg_match_all('/```sql\n(.*?)```/s', file_get_contents(resource_path('assistant/mapa-de-datos.md')), $map_blocks);

        foreach ($map_blocks[1] as $index => $sql) {
            $this->assertNotSame('', $gate->prepare($user, str_replace(['[ROLLO]', '[REFERENCIA]'], ['ROLLO 1', 'ABC'], $sql))['sql'], "mapa de datos, consulta {$index}");
            $count++;
        }

        $this->assertGreaterThan(20, $count);
    }

    public function test_el_ejemplo_sin_resultados_empieza_con_no_hay_en_las_guias_y_en_las_instrucciones(): void
    {
        foreach (['trazabilidad', 'programacion', 'productividad', 'turnos'] as $guide) {
            $text = file_get_contents(resource_path("assistant/guias/{$guide}.md"));

            $this->assertSame(1, preg_match('/Ejemplo sin resultados: «([^»]+)»/u', $text, $example), "{$guide}: falta el ejemplo sin resultados");
            $this->assertStringStartsWith('No hay ', $example[1], "{$guide}: el ejemplo sin resultados no empieza con «No hay»");
            $this->assertStringContainsString('Si quieres,', $text, "{$guide}: faltan las alternativas");
        }

        $instructions = (new KanriAssistant($this->makeUser(['assistant.chat']), 'claude-sonnet-5-5'))->instructions();

        $this->assertStringContainsString('Ejemplo sin resultados: «No hay lotes programados en lavandería para hoy, miércoles 16 de diciembre.»', $instructions);
        $this->assertStringContainsString('NO empieza con «Te muestro…»', $instructions);
    }

    public function test_el_mapa_explica_los_metros_disponibles_de_un_rollo(): void
    {
        $map = file_get_contents(resource_path('assistant/mapa-de-datos.md'));

        $this->assertStringContainsString('Metros disponibles de un rollo', $map);
        $this->assertStringContainsString('settings.values.meters', $map);
        $this->assertStringContainsString('settings.quantity', $map);
        $this->assertStringContainsString('Sí puedes consultar esa disponibilidad', $map);
        $this->assertStringContainsString('nunca saques la tela ni el color de ahí', $map);
        $this->assertStringContainsString("model_type = 'App\\\\Models\\\\Color'", $map);
    }

    public function test_activo_se_define_por_deleted_at_y_ninguna_regla_usa_end_date_como_activo(): void
    {
        $wrong = '/sin end_date|end_date\s+IS\s+NULL|end_date\s*=\s*activo|activo\s*=\s*(sin\s+)?end_date|end_date\s+(vac[ií]o|nulo)/iu';
        $files = [resource_path('assistant/mapa-de-datos.md'), ...glob(resource_path('assistant/guias/*.md'))];

        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression($wrong, file_get_contents($file), basename($file).': usa end_date como «activo»');
        }

        $instructions = (new KanriAssistant($this->makeUser(['assistant.chat']), 'claude-sonnet-5-5'))->instructions();
        $map = file_get_contents(resource_path('assistant/mapa-de-datos.md'));

        $this->assertDoesNotMatchRegularExpression($wrong, $instructions);
        $this->assertStringContainsString('activo si `deleted_at` es NULL', $map);
        $this->assertStringContainsString('include_deleted = true', $map);
        $this->assertStringContainsString('Activo e inactivo', $instructions);
    }

    public function test_las_unidades_pendientes_no_se_llaman_en_camino_en_las_columnas_ni_en_lo_que_se_dice(): void
    {
        $text = file_get_contents(resource_path('assistant/guias/trazabilidad.md'));
        preg_match_all('/AS `([^`]+)`/', $text, $names);

        $this->assertContains('Unidades pendientes', $names[1]);
        $this->assertNotContains('En camino', $names[1]);
        $this->assertStringContainsString('unidades pendientes por aceptar', $text);
        $this->assertStringNotContainsString('tienen unidades en camino', $text);
    }

    public function test_la_eficiencia_total_va_en_una_consulta_aparte_sin_with_rollup(): void
    {
        $text = file_get_contents(resource_path('assistant/guias/productividad.md'));

        $this->assertStringNotContainsString('WITH ROLLUP', $text);
        $this->assertStringContainsString("'Total del proceso' AS `Puesto`", $text);
    }

    public function test_las_guias_no_usan_palabras_que_la_gente_no_entiende(): void
    {
        foreach (['trazabilidad', 'programacion', 'productividad', 'turnos'] as $guide) {
            $text = file_get_contents(resource_path("assistant/guias/{$guide}.md"));
            $before_suggestions = explode('## Sugerencias', $text)[0];
            $presentation = explode('## Cómo presentar el resultado', $before_suggestions)[1] ?? '';
            $presentation = explode('## Ejemplos', $presentation)[0];

            preg_match_all('/AS `([^`]+)`/', $before_suggestions, $names);
            $words = implode(' ', array_unique($names[1]));

            foreach (['saldo', 'registros', 'ángulo'] as $word) {
                $this->assertStringNotContainsStringIgnoringCase($word, $words, "{$guide}: un nombre de columna usa «{$word}»");
            }
            $this->assertStringNotContainsStringIgnoringCase('filas', $words, "{$guide}: un nombre de columna usa «filas»");
            $this->assertStringContainsString('nunca usas', mb_strtolower(substr($presentation, strpos($presentation, 'Palabras') ?: 0)), "{$guide}: falta la regla de lenguaje");
        }
    }

    public function test_el_modelo_por_defecto_es_haiku_y_las_instrucciones_no_dependen_del_modelo(): void
    {
        $user = $this->makeUser(['assistant.chat']);
        $haiku = (new KanriAssistant($user, 'claude-haiku-5-5'))->instructions();
        $sonnet = (new KanriAssistant($user, 'claude-sonnet-5-5'))->instructions();

        $this->assertSame($sonnet, $haiku);
        $this->assertStringNotContainsString('cambiar a Sonnet', $haiku);
        $this->assertSame('claude-haiku-5-5', config('assistant_chat.model'));
    }
}
