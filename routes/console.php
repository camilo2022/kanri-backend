<?php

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
