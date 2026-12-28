<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\City;
use App\Models\Collection;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Visit;
use Closure;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Filas del reporte de visitas (settings.service de su reporte apunta a esta clase): una fila por visita. Es un reporte calculado porque la visita no
 * guarda la correría: es la que estaba vigente en la fecha programada.
 *
 * Cada fila es ['values' => [clave => valor], 'style' => estilo de la fila, 'level' => agrupación en Excel, 'model' => Visit].
 * ReportController la proyecta a las columnas que eligió el usuario.
 */
class VisitReportService
{
    public const COLUMNS = [
        'collection', 'seller', 'visited_type', 'customer', 'company', 'branch', 'city', 'visited_branch',
        'scheduled_date', 'started_at', 'ended_at', 'duration', 'distance', 'status', 'observations',
    ];

    /**
     * Filas del reporte y total de visitas. Con $page solo arma esa página (en pantalla); sin ella, todas (Excel).
     * $filters trae solo la correría (la calcula el servicio); los demás filtros llegan en $scope, que los aplica por su data_key sobre las visitas.
     *
     * @return array{rows: array, lots: int}
     */
    public function rows(array $filters, ?int $page = null, int $per_page = 50, ?Closure $scope = null): array
    {
        $collections = Collection::withTrashed()->whereIn('id', (array) ($filters[Collection::class] ?? []))->get()
            ->filter(fn ($collection) => data_get($collection->settings, 'start_date') && data_get($collection->settings, 'end_date'));

        if ($collections->isEmpty()) {
            return ['rows' => [], 'lots' => 0];
        }

        $visits = ($scope ? $scope(Visit::query()) : Visit::query())
            ->where(fn ($query) => $collections->each(fn ($collection) => $query->orWhereBetween('scheduled_date', [data_get($collection->settings, 'start_date'), data_get($collection->settings, 'end_date')])));

        $lots = (clone $visits)->count();

        $rows = $visits->with([
            'employee' => ['person'],
            'visited' => fn (MorphTo $morph) => $morph->morphWith([Company::class => ['customer'], Branch::class => ['company' => ['customer'], 'location']]),
            'branch',
        ])
            ->orderBy('scheduled_date')->orderBy('employee_id')->orderBy('id')
            ->when($page, fn ($query) => $query->forPage($page, $per_page))
            ->get()
            ->map(fn ($visit) => ['values' => $this->values($visit, $collections), 'style' => null, 'level' => 0, 'model' => $visit])
            ->all();

        return ['rows' => $rows, 'lots' => $lots];
    }

    private function values(Visit $visit, $collections): array
    {
        $visited = $visit->visited;
        $branch = $visited instanceof Branch ? $visited : null;
        $company = $visited instanceof Company ? $visited : $branch?->company;
        $customer = $visited instanceof Customer ? $visited : $company?->customer;
        $date = $visit->scheduled_date->format('Y-m-d');
        $minutes = $visit->started_at && $visit->ended_at ? (int) $visit->started_at->diffInMinutes($visit->ended_at) : null;

        return [
            'collection' => $collections->first(fn ($collection) => $date >= data_get($collection->settings, 'start_date') && $date <= data_get($collection->settings, 'end_date'))?->name,
            'seller' => trim(($visit->employee?->person?->names ?? '').' '.($visit->employee?->person?->last_names ?? '')) ?: null,
            'visited_type' => match (true) {
                $branch !== null => 'Sucursal',
                $company !== null => 'Razón social',
                default => 'Cliente',
            },
            'customer' => $customer?->name,
            'company' => $company?->name,
            'branch' => $branch ? $branch->code.' - '.$branch->name : null,
            'city' => $branch?->location instanceof City ? $branch->location->name : null,
            'visited_branch' => $visit->branch ? $visit->branch->code.' - '.$visit->branch->name : null,
            'scheduled_date' => $visit->scheduled_date->format('d-m-Y'),
            'started_at' => $visit->started_at?->format('d-m-Y h:i A'),
            'ended_at' => $visit->ended_at?->format('d-m-Y h:i A'),
            'duration' => $minutes === null ? null : ($minutes >= 60 ? intdiv($minutes, 60).' h '.($minutes % 60).' min' : $minutes.' min'),
            'distance' => $visit->distance,
            'status' => $visit->status,
            'observations' => collect($visit->observations)->pluck('text')->implode(' | ') ?: null,
        ];
    }
}
