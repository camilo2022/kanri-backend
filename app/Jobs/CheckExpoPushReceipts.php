<?php

namespace App\Jobs;

use App\Models\Notification;
use App\Services\ExpoPushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class CheckExpoPushReceipts implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /**
     * @param  array<string, int>  $tickets  id del ticket de Expo → id de la sesión que recibió el push
     */
    public function __construct(public array $tickets)
    {
        $this->onQueue(Notification::QUEUE);
    }

    public function handle(ExpoPushService $expo_push_service): void
    {
        try {
            $expo_push_service->receipts($this->tickets);
        } catch (Throwable $e) {
            Log::warning('No se pudieron consultar los recibos de Expo: '.$e->getMessage());
        }
    }
}
