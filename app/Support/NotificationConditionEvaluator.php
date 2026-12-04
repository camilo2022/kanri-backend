<?php

namespace App\Support;

class NotificationConditionEvaluator
{
    /**
     * Todas las condiciones deben cumplirse (Y); una lista vacía significa «siempre». `$values` trae el valor de cada campo
     * del disparador; un campo que no viene no se cumple. Operadores: `=` y `!=`.
     */
    public static function passes(array $conditions, array $values): bool
    {
        foreach ($conditions as $condition) {
            $condition = (array) $condition;
            $field = $condition['field'] ?? null;

            if (! array_key_exists($field, $values)) {
                return false;
            }

            $equal = (string) $values[$field] === (string) ($condition['value'] ?? '');

            $passes = match ($condition['operator'] ?? '=') {
                '=' => $equal,
                '!=' => ! $equal,
                default => false,
            };

            if (! $passes) {
                return false;
            }
        }

        return true;
    }
}
