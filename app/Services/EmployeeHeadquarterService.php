<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Subzone;
use App\Models\Zone;

/**
 * Sedes a las que un empleado tiene acceso, de a una. El pedido indica la sede en la que se crea (`headquarter_id`).
 */
class EmployeeHeadquarterService
{
    /**
     * Da acceso a una sede; si el empleado ya la tenía no hace nada.
     */
    public function assign(Employee $employee, int $headquarter_id): void
    {
        if (! $employee->headquarters()->whereKey($headquarter_id)->exists()) {
            $employee->auditAttach('headquarters', [$headquarter_id]);
        }
    }

    /**
     * Quita el acceso a una sede, y las bodegas, zonas y subzonas del empleado que ninguna otra sede suya atiende.
     */
    public function remove(Employee $employee, int $headquarter_id): void
    {
        $employee->auditDetach('headquarters', [$headquarter_id]);

        $headquarters = $employee->headquarters()->pluck('headquarters.id');
        $warehouses = $employee->warehouses()
            ->whereDoesntHave('headquarters', fn ($query) => $query->whereIn('headquarters.id', $headquarters))
            ->pluck('subitems.id')->all();

        if ($warehouses) {
            $employee->auditDetach('warehouses', $warehouses);
        }

        $zoning = app(EmployeeZoningService::class);
        $zoning->remove(
            $employee,
            $employee->zones()->pluck('subitems.id')->diff($zoning->allowedIds($employee, Zone::class))->values()->all(),
            $employee->subzones()->pluck('subitems.id')->diff($zoning->allowedIds($employee, Subzone::class))->values()->all(),
        );
    }
}
