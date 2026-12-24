<?php

use App\Jobs\CalculateRankings;
use App\Jobs\SyncInventories;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Se programa con un callback y no con Schedule::command(): este corre dentro del mismo proceso y no necesita `proc_open`,
// que los hostings cPanel suelen tener desactivada (Schedule::command lanza el comando en un proceso aparte con proc_open)
Schedule::call(fn () => Artisan::call('notifications:without-movement'))
    ->name('notifications:without-movement')
    ->dailyAt('00:00')
    ->withoutOverlapping();

// Red de seguridad del chat de Blessi: borra de storage/app/temp/assistant las tablas en caché (ds_chat_*) y los restos chat_* con más de una hora
Schedule::call(fn () => Artisan::call('assistant:clean-temp'))
    ->name('assistant:clean-temp')
    ->hourly()
    ->withoutOverlapping();

// Adjuntos guardados del chat de Blessi: cada noche (00:00 Bogotá) borra las carpetas de fecha con más de ASSISTANT_CHAT_ATTACHMENT_DAYS días
Schedule::call(fn () => Artisan::call('assistant:clean-attachments'))
    ->name('assistant:clean-attachments')
    ->dailyAt('00:00')
    ->timezone('America/Bogota')
    ->withoutOverlapping();

// Inventario de las bodegas con Siesa y Visual TNS: a las 6:00 a. m. y a mediodía
Schedule::job(new SyncInventories)
    ->name('inventories:sync')
    ->twiceDaily(6, 12)
    ->timezone('America/Bogota')
    ->withoutOverlapping();

// Niveles de las razones sociales y rangos de las sucursales con los pedidos del último año: cada noche
Schedule::job(new CalculateRankings)
    ->name('rankings:calculate')
    ->dailyAt('00:00')
    ->timezone('America/Bogota')
    ->withoutOverlapping();
