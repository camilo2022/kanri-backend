<?php

namespace App\Console\Commands;

use App\Support\TestDatabase;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class PrepareTestDatabase extends Command
{
    protected $signature = 'test:prepare';

    protected $description = 'Crea la base de pruebas (kanri_testing), la migra desde cero y carga lo básico (ítems, módulos, roles y permisos). Solo puede tocar kanri_testing';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('No se puede ejecutar en producción.');

            return self::FAILURE;
        }

        TestDatabase::point();

        $database = TestDatabase::NAME;

        if (! str_ends_with($database, '_testing')) {
            $this->error('El nombre de la base de pruebas debe terminar en _testing.');

            return self::FAILURE;
        }

        $connection = config('database.default');
        config(["database.connections.{$connection}.database" => null]);
        DB::purge($connection);
        DB::connection($connection)->statement("create database if not exists `{$database}` character set utf8mb4 collate utf8mb4_unicode_ci");
        config(["database.connections.{$connection}.database" => $database]);
        DB::purge($connection);

        TestDatabase::assertSafe();

        $this->info("Preparando {$database}…");
        Artisan::call('migrate:fresh', ['--database' => $connection, '--force' => true], $this->output);

        foreach (['RolesAndPermissionsSeeder', 'ItemsAndSubitemsSeeder', 'ModulesAndSubmodulesSeeder'] as $seeder) {
            Artisan::call('db:seed', ['--class' => "Database\Seeders\\".$seeder, '--database' => $connection, '--force' => true], $this->output);
        }

        $this->info("{$database} lista. Corre las pruebas con: php artisan test");

        return self::SUCCESS;
    }
}
