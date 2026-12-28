<?php

namespace App\Services;

use App\Models\City;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sucursales de los clientes que puede ver un empleado según sus zonas.
 */
class BranchZoningService
{
    /**
     * Sucursales cuya ciudad es de la zona y/o de la subzona indicadas (filtro opcional de las listas).
     */
    public function inZone(Builder $query, ?int $zone_id, ?int $subzone_id): Builder
    {
        return $query->when($zone_id || $subzone_id, fn (Builder $branches) => $branches->whereHasMorph('location', [City::class], function (Builder $city) use ($zone_id, $subzone_id) {
            $city->when($zone_id, fn (Builder $q) => $q->whereHas('zone', fn (Builder $zone) => $zone->where('subitems.id', $zone_id)))
                ->when($subzone_id, fn (Builder $q) => $q->whereHas('subzone', fn (Builder $subzone) => $subzone->where('subitems.id', $subzone_id)));
        }));
    }

    /**
     * Sucursales que un empleado puede visitar: las de sus zonas (vendedor) y las que tiene asociadas (mercaderista).
     */
    public function visitableBy(Builder $query, Employee $employee): Builder
    {
        return $query->where(fn (Builder $branches) => $branches
            ->where(fn (Builder $zoned) => $this->visibleTo($zoned, $employee))
            ->orWhereHas('employee', fn (Builder $assigned) => $assigned->whereKey($employee->id)));
    }

    /**
     * Una ciudad con subzona se ve si el empleado tiene esa subzona; una ciudad con zona pero sin subzona, si tiene la zona.
     * Una sucursal sin ciudad (solo departamento o país) no tiene zona: la ve todo empleado con zonas.
     * Un empleado sin zonas asignadas (o un usuario sin empleado) no ve nada.
     */
    public function visibleTo(Builder $query, ?Employee $employee): Builder
    {
        if (! $employee || ! $employee->zones()->exists()) {
            return $query->whereRaw('1 = 0');
        }

        $zones = $employee->zones()->pluck('subitems.id');
        $subzones = $employee->subzones()->pluck('subitems.id');

        return $query->where(fn (Builder $branches) => $branches
            ->where('location_type', '<>', City::class)
            ->orWhereHasMorph('location', [City::class], function (Builder $city) use ($zones, $subzones) {
                $city->where(function (Builder $visible) use ($zones, $subzones) {
                    $visible->whereHas('subzone', fn (Builder $subzone) => $subzone->whereIn('subitems.id', $subzones))
                        ->orWhere(fn (Builder $without) => $without->whereDoesntHave('subzone')
                            ->whereHas('zone', fn (Builder $zone) => $zone->whereIn('subitems.id', $zones)));
                });
            }));
    }
}
