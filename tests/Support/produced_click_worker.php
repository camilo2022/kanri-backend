<?php

/*
 * Proceso de apoyo de ProducedConcurrencyTest: da varios +1 seguidos a un trabajo, esperando a una hora común para que todos los
 * procesos toquen a la vez. Usa kanri_testing y la caché en base de datos (los candados tienen que verse entre procesos).
 * Uso: php produced_click_worker.php {trabajo} {traslado} {clics} {hora_de_inicio}
 */

[$script, $detail_id, $movement_detail_id, $clicks, $start_at] = $argv;

foreach (['APP_ENV' => 'testing', 'DB_DATABASE' => 'kanri_testing', 'DB_CONNECTION' => 'mysql', 'DB_URL' => '', 'CACHE_STORE' => 'database', 'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array'] as $key => $value) {
    putenv("{$key}={$value}");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

App\Support\TestDatabase::point();
App\Support\TestDatabase::assertSafe();

if (config('database.connections.mysql.database') !== 'kanri_testing' || config('cache.default') !== 'database') {
    fwrite(STDERR, "ABORTADO: la conexión no apunta a kanri_testing con caché en base de datos\n");
    exit(2);
}

config(['audit.console' => true]);

$service = app(App\Services\ProductivityDetailService::class);
$detail = App\Models\ProductivityDetail::findOrFail((int) $detail_id);
$add = new ReflectionMethod($service, 'addProduced');

while (microtime(true) < (float) $start_at) {
    usleep(200);
}

$errors = 0;
for ($i = 0; $i < (int) $clicks; $i++) {
    try {
        $add->invoke($service, $detail, (int) $movement_detail_id, 1);
    } catch (Throwable $e) {
        $errors++;
        fwrite(STDERR, get_class($e).': '.$e->getMessage()."\n");
    }
}

echo json_encode(['errors' => $errors]), "\n";
