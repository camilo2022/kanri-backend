<?php

namespace App\Support;

use RuntimeException;

/**
 * Seguro de la base de pruebas: ninguna conexión que pueda usar el código (incluida la de solo lectura del asistente)
 * apunta a una base que no termine en `_testing`. Lo usan el comando `test:prepare` y el TestCase.
 */
class TestDatabase
{
    public const NAME = 'kanri_testing';

    public static function point(): void
    {
        foreach (config('database.connections') as $name => $connection) {
            if (in_array($connection['driver'] ?? null, ['mysql', 'mariadb'], true)) {
                config(["database.connections.{$name}.database" => self::NAME, "database.connections.{$name}.url" => null]);
                app('db')->purge($name);
            }
        }
    }

    public static function assertSafe(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('La base de pruebas no se puede usar en producción.');
        }

        $default = config('database.default');

        if (! in_array(config("database.connections.{$default}.driver"), ['mysql', 'mariadb'], true)) {
            throw new RuntimeException("La conexión por defecto «{$default}» no es MySQL: las pruebas necesitan MySQL.");
        }

        foreach (config('database.connections') as $name => $connection) {
            if (! in_array($connection['driver'] ?? null, ['mysql', 'mariadb'], true)) {
                continue;
            }

            $database = (string) ($connection['database'] ?? '');

            if (! str_ends_with($database, '_testing') || ! empty($connection['url'])) {
                throw new RuntimeException("La conexión «{$name}» apunta a «{$database}»: las pruebas solo pueden usar bases que terminen en _testing.");
            }

            if ($name !== $default) {
                continue;
            }

            $actual = app('db')->connection($name)->selectOne('select database() as db')->db ?? null;

            if (! is_string($actual) || ! str_ends_with($actual, '_testing')) {
                throw new RuntimeException("La conexión «{$name}» está conectada a «{$actual}»: se cancela.");
            }
        }
    }
}
