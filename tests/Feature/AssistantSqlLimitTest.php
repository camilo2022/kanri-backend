<?php

namespace Tests\Feature;

use App\Services\AssistantSqlLimit;
use Tests\TestCase;

/**
 * El LIMIT final de una consulta que va a una tabla del chat sube al tope de la tabla; los de subconsultas no se tocan.
 */
class AssistantSqlLimitTest extends TestCase
{
    private function raise(string $sql, int $max = 5000): array
    {
        return app(AssistantSqlLimit::class)->raise($sql, $max);
    }

    public function test_el_limit_final_se_reemplaza_por_el_tope_de_la_tabla(): void
    {
        $result = $this->raise('SELECT a FROM t WHERE x = 1 ORDER BY a LIMIT 50');

        $this->assertSame('SELECT a FROM t WHERE x = 1 ORDER BY a LIMIT 5000', $result['sql']);
        $this->assertSame(50, $result['original']);
    }

    public function test_con_punto_y_coma_o_en_minusculas_tambien_se_reemplaza(): void
    {
        $this->assertSame('select a from t limit 5000', $this->raise("select a from t limit 50 ;\n")['sql']);
    }

    public function test_el_limit_de_una_subconsulta_no_se_toca(): void
    {
        $sql = 'SELECT a, (SELECT b FROM u WHERE u.t_id = t.id ORDER BY b LIMIT 1) AS primero FROM t ORDER BY a';
        $result = $this->raise($sql);

        $this->assertSame($sql, $result['sql']);
        $this->assertNull($result['original']);
    }

    public function test_con_subconsulta_y_limit_final_solo_cambia_el_final(): void
    {
        $result = $this->raise('SELECT a, (SELECT b FROM u WHERE u.t_id = t.id ORDER BY b LIMIT 1) AS primero FROM t ORDER BY a LIMIT 50');

        $this->assertSame('SELECT a, (SELECT b FROM u WHERE u.t_id = t.id ORDER BY b LIMIT 1) AS primero FROM t ORDER BY a LIMIT 5000', $result['sql']);
        $this->assertSame(50, $result['original']);
    }

    public function test_una_consulta_sin_limit_sigue_igual(): void
    {
        $sql = 'SELECT a FROM t ORDER BY a';
        $result = $this->raise($sql);

        $this->assertSame($sql, $result['sql']);
        $this->assertNull($result['original']);
    }

    public function test_un_limit_igual_o_mayor_al_tope_sigue_igual(): void
    {
        $this->assertNull($this->raise('SELECT a FROM t LIMIT 5000')['original']);
        $this->assertNull($this->raise('SELECT a FROM t LIMIT 9000')['original']);
    }

    public function test_el_texto_limit_dentro_de_una_cadena_no_se_toca(): void
    {
        $sql = "SELECT a FROM t WHERE nota = 'LIMIT 5' ORDER BY a";

        $this->assertSame($sql, $this->raise($sql)['sql']);
    }

    public function test_con_offset_se_cambia_solo_la_cantidad(): void
    {
        $this->assertSame('SELECT a FROM t LIMIT 5000 OFFSET 20', $this->raise('SELECT a FROM t LIMIT 50 OFFSET 20')['sql']);
        $this->assertSame('SELECT a FROM t LIMIT 20, 5000', $this->raise('SELECT a FROM t LIMIT 20, 50')['sql']);
    }

    public function test_una_consulta_con_limit_y_algo_mas_despues_no_se_toca(): void
    {
        $sql = 'SELECT a FROM t LIMIT 50 UNION SELECT a FROM u';

        $this->assertSame($sql, $this->raise($sql)['sql']);
    }
}
