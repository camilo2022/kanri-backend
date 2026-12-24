<?php

namespace App\Jobs;

use App\Models\Warehouse;
use App\Services\InventorySyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Sincroniza el inventario de las bodegas que tienen sistemas en `settings.syncs`. Las que no tienen (proyección, preventa)
 * no se tocan. Si una bodega falla queda en el log, conserva su inventario y se sigue con la siguiente.
 */
class SyncInventories implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 80;

    public function handle(InventorySyncService $service): void
    {
        $warehouses = Warehouse::with(['headquarters'])->get()->filter(fn (Warehouse $warehouse) => ! empty($warehouse->settings->syncs));

        foreach ($warehouses as $warehouse) {
            try {
                Log::info('Inventario sincronizado: '.$warehouse->name, $service->sync($warehouse));
            } catch (\Throwable $e) {
                Log::error('No se sincronizó el inventario de '.$warehouse->name.': '.$e->getMessage());
            }
        }
    }
}
