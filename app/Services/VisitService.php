<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\User;
use App\Models\Visit;

/**
 * Ciclo de una visita: iniciar (guarda dónde estaba y detecta la sucursal), cerrar y agregar observaciones.
 */
class VisitService
{
    public function __construct(private GeolocationService $geolocation) {}

    /**
     * Qué puede visitar un empleado: el vendedor (con zonas) un cliente, una razón social o una sucursal; la mercaderista, solo sus sucursales.
     *
     * @return array<int, class-string>
     */
    public function visitedTypes(Employee $employee): array
    {
        return $employee->zones()->exists() ? [Customer::class, Company::class, Branch::class] : [Branch::class];
    }

    /**
     * Las visitas se inician, cierran y comentan solo por el empleado que las hace.
     */
    public function ownerError(Visit $visit, ?User $user): ?string
    {
        return $user?->employee_id === $visit->employee_id ? null : 'La visita es de otro empleado.';
    }

    /**
     * Pasa la visita a «En curso». La sucursal detectada es la más cercana de lo visitado (la sucursal o las de la razón
     * social) si estaba dentro del radio; la distancia se guarda aunque estuviera lejos. El radio es el de la razón social (150 m si no lo tiene).
     */
    public function start(Visit $visit, float $latitude, float $longitude): void
    {
        $visited = $visit->visited;
        $branches = $visited instanceof Branch ? collect([$visited]) : $visited->branches()->get();
        $branches->each->loadMissing('company');

        $nearest = $branches
            ->filter(fn (Branch $branch) => $branch->latitude !== null && $branch->longitude !== null)
            ->map(fn (Branch $branch) => ['branch' => $branch, 'distance' => $this->geolocation->distance($latitude, $longitude, $branch->latitude, $branch->longitude)])
            ->sortBy('distance')
            ->first();

        $visit->status = Visit::IN_PROGRESS;
        $visit->started_at = now();
        $visit->start_latitude = $latitude;
        $visit->start_longitude = $longitude;
        $visit->distance = $nearest ? (int) round($nearest['distance']) : null;
        $visit->branch_id = $nearest && $nearest['distance'] <= $this->radius($nearest['branch']) ? $nearest['branch']->id : null;
        $visit->save();
    }

    /**
     * Radio en metros de la razón social de la sucursal (settings.visit.radius) o el general de config/kanri.php.
     */
    private function radius(Branch $branch): int
    {
        return (int) data_get($branch->company?->settings, 'visit.radius', config('kanri.visit_radius'));
    }

    /**
     * Cierra la visita como «Efectiva» o «Sin venta».
     */
    public function finish(Visit $visit, float $latitude, float $longitude, string $status, ?string $observation, int $employee_id): void
    {
        if ($observation) {
            $this->observe($visit, $observation, $employee_id, false);
        }

        $visit->status = $status;
        $visit->ended_at = now();
        $visit->end_latitude = $latitude;
        $visit->end_longitude = $longitude;
        $visit->save();
    }

    /**
     * Agrega una observación al final de la lista.
     */
    public function observe(Visit $visit, string $text, int $employee_id, bool $save = true): void
    {
        $visit->observations = [...($visit->observations ?? []), [
            'text' => $text,
            'employee_id' => $employee_id,
            'created_at' => now()->format('Y-m-d H:i:s'),
        ]];

        if ($save) {
            $visit->save();
        }
    }
}
