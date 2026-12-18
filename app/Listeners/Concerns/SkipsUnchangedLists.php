<?php

namespace App\Listeners\Concerns;

use Illuminate\Support\Collection;

/**
 * Spatie lanza sus eventos aunque la lista no cambie (por ejemplo, sincronizar roles vacíos). Con esto el oyente no deja una
 * auditoría cuando la lista de antes y la de después tienen los mismos nombres.
 */
trait SkipsUnchangedLists
{
    protected function unchanged(Collection $before, Collection $after): bool
    {
        return $before->pluck('name')->sort()->values()->all() === $after->pluck('name')->sort()->values()->all();
    }
}
