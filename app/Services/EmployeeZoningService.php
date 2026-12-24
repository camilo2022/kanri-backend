<?php

namespace App\Services;

use App\Models\Subzone;
use App\Models\Employee;
use App\Models\Zone;
use Illuminate\Support\Collection;

/**
 * Zonas y subzonas que se le pueden asignar a un empleado: solo las que atienden sus sedes. Al quitárselas deja también de liderarlas.
 */
class EmployeeZoningService
{
    /**
     * @param  class-string<Zone|Subzone>  $type
     * @return Collection<int, int>
     */
    public function allowedIds(Employee $employee, string $type): Collection
    {
        $relation = $type === Zone::class ? 'zones' : 'subzones';

        return $employee->headquarters()->with($relation)->get()
            ->flatMap(fn ($headquarter) => $headquarter->{$relation}->pluck('id'))
            ->unique()
            ->values();
    }

    /** Quita zonas y subzonas al empleado, y el liderazgo que su usuario tenga en ellas. */
    public function remove(Employee $employee, array $zones, array $subzones): void
    {
        foreach (['subzones' => [Subzone::class, $subzones], 'zones' => [Zone::class, $zones]] as $relation => [$model, $ids]) {
            if (! $ids) {
                continue;
            }

            $employee->auditDetach($relation, $ids);

            $model::whereKey($ids)->whereHas('users', fn ($user) => $user->where('employee_id', $employee->id))->get()
                ->each(fn ($led) => $led->auditDetach('users', $led->users()->where('employee_id', $employee->id)->pluck('users.id')->all()));
        }
    }
}
