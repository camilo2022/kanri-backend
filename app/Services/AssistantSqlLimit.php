<?php

namespace App\Services;

use App\Mcp\Support\SqlGate;
use ReflectionMethod;

/**
 * Sube el LIMIT final de una consulta que va a una tabla del chat. Las consultas de ejemplo y las que escribe Claude suelen
 * terminar en LIMIT 50 (su tope para leer en texto); como la tabla vuelve a ejecutar la misma consulta, ese LIMIT cortaba la
 * tabla en 50 filas aunque hubiera cientos. Solo cambia el LIMIT del final de la consulta principal, nunca el de una
 * subconsulta, y lo hace con los tokens de SqlGate, sin buscar texto con expresiones regulares.
 */
class AssistantSqlLimit
{
    public function __construct(private SqlGate $gate) {}

    /**
     * @return array{sql: string, original: int|null} `original` es el LIMIT que había, solo si se cambió
     */
    public function raise(string $sql, int $max_rows): array
    {
        $text = rtrim(trim($sql), " \t\n\r;");
        $tokens = $this->tokens($text);

        $depth = 0;
        $limit = null;

        foreach ($tokens as $index => $token) {
            if ($token['t'] === 'sym' && $token['v'] === '(') {
                $depth++;
            } elseif ($token['t'] === 'sym' && $token['v'] === ')') {
                $depth--;
            } elseif ($depth === 0 && $token['t'] === 'word' && strtoupper($token['v']) === 'LIMIT') {
                $limit = $index;
            }
        }

        if ($limit === null) {
            return ['sql' => $sql, 'original' => null];
        }

        $rest = array_slice($tokens, $limit + 1);
        $words = array_map(fn (array $token) => $token['t'] === 'word' ? strtoupper($token['v']) : $token['v'], $rest);

        $count = match (true) {
            $this->shape($rest, $words, ['num']) || $this->shape($rest, $words, ['num', 'OFFSET', 'num']) => 0,
            $this->shape($rest, $words, ['num', ',', 'num']) => 2,
            default => null,
        };

        if ($count === null || (int) $rest[$count]['v'] >= $max_rows) {
            return ['sql' => $sql, 'original' => null];
        }

        $number = $rest[$count];

        return [
            'sql' => substr($text, 0, $number['s']).$max_rows.substr($text, $number['e']),
            'original' => (int) $number['v'],
        ];
    }

    /**
     * ¿Lo que sigue al LIMIT es exactamente esta forma? Así no se toca un LIMIT que no sea el final de la consulta.
     *
     * @param  array<int, array{t: string, v: string, s: int, e: int}>  $rest
     * @param  array<int, string>  $words
     * @param  array<int, string>  $shape
     */
    private function shape(array $rest, array $words, array $shape): bool
    {
        if (count($rest) !== count($shape)) {
            return false;
        }

        foreach ($shape as $position => $expected) {
            $matches = $expected === 'num' ? $rest[$position]['t'] === 'num' && ctype_digit($rest[$position]['v']) : $words[$position] === $expected;

            if (! $matches) {
                return false;
            }
        }

        return true;
    }

    /**
     * El tokenizador de SqlGate es privado y app/Mcp no se toca: se usa tal cual está, para que esta lectura y la revisión de la
     * consulta nunca difieran.
     *
     * @return array<int, array{t: string, v: string, s: int, e: int}>
     */
    private function tokens(string $text): array
    {
        $tokenize = new ReflectionMethod(SqlGate::class, 'tokenize');

        return $tokenize->invoke($this->gate, $text);
    }
}
