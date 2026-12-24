<?php

namespace App\Jobs;

use App\Services\RankingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Recalcula cada noche los niveles de las razones sociales y los rangos de las sucursales.
 */
class CalculateRankings implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 80;

    public function handle(RankingService $service): void
    {
        Log::info('Niveles y rangos recalculados', $service->calculate());
    }
}
