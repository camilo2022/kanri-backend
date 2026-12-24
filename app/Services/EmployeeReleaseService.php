<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Subzone;
use App\Models\Visit;
use App\Models\Zone;

/**
 * Lo que se suelta cuando un empleado se da de baja: sedes, zonas, subzonas, marcas, bodegas, clientes a su cargo, el liderazgo de
 * zonas y subzonas, y sus visitas programadas. Al restaurar el empleado no se reasigna nada: se vuelve a asociar a mano.
 */
class EmployeeReleaseService
{
    private const RELATIONS = ['headquarters', 'zones', 'subzones', 'trademarks', 'warehouses', 'companies', 'branches'];

    public function release(Employee $employee): void
    {
        foreach (self::RELATIONS as $relation) {
            $ids = $employee->{$relation}()->pluck($employee->{$relation}()->getRelated()->getQualifiedKeyName())->all();

            if ($ids) {
                $employee->auditDetach($relation, $ids);
            }
        }

        foreach ([Zone::class, Subzone::class] as $model) {
            $model::whereHas('users', fn ($user) => $user->where('employee_id', $employee->id))->get()
                ->each(fn ($led) => $led->auditDetach('users', $led->users()->where('employee_id', $employee->id)->pluck('users.id')->all()));
        }

        Visit::where('employee_id', $employee->id)->where('status', Visit::PROGRAMMED)->get()->each(function (Visit $visit) {
            $visit->status = Visit::CANCELLED;
            $visit->save();
            $visit->delete();
        });
    }
}
