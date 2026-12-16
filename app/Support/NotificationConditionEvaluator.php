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

    /**
     * Parámetros numéricos de la alerta (por ejemplo los días sin movimiento): el valor del evento debe ser igual o mayor
     * que el que fijó la alerta. Una alerta sin el parámetro no se cumple.
     */
    public static function passesParameters(array $parameters, array $limits, array $values): bool
    {
        foreach ($parameters as $parameter) {
            $parameter = (array) $parameter;
            $limit = $limits[$parameter['key']] ?? null;
            $value = $values[$parameter['key']] ?? null;

            if ($limit === null || $value === null || (float) $value < (float) $limit) {
                return false;
            }
        }

        return true;
    }
}
