<?php

namespace App\Services;

use App\Models\Collection;

class CollectionService
{
    /**
     * Colección (correría) vigente hoy: la que tiene la fecha de hoy entre su `start_date` y su `end_date`, o null si no hay.
     */
    public function current(): ?Collection
    {
        $today = now()->toDateString();

        return Collection::query()
            ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(settings, '$.start_date')) <= ?", [$today])
            ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(settings, '$.end_date')) >= ?", [$today])
            ->orderByDesc('id')
            ->first();
    }
}
