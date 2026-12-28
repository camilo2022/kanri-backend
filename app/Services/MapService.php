<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\City;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Geolocation;
use App\Models\Visit;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Datos del submódulo Mapas: dónde están los clientes y qué recorrido hicieron los vendedores y las mercaderistas.
 * Los puntos y líneas van en `map` como GeoJSON (el formato de los mapas de la web y el móvil), con las coordenadas [longitud, latitud].
 */
class MapService
{
    /** Minutos sin ningún punto a partir de los cuales el tramo se marca como «sin señal»: no se sabe por dónde pasó. */
    private const GAP_MINUTES = 20;

    /** Metros que la línea dibujada puede apartarse, como mucho, de los puntos GPS: conserva la forma de las calles y solo omite los puntos que van en línea recta. */
    private const TOLERANCE_METERS = 8;

    public function __construct(private BranchZoningService $zoning) {}

    /**
     * Sucursales de los clientes. La zona y la subzona acotan todo; el cliente, la razón social y la sucursal van en cascada.
     * `customers` son los clientes que se pueden elegir y `companies` las razones sociales del cliente elegido con sus sucursales.
     *
     * @param  array{zone_id: ?int, subzone_id: ?int, customer_id: ?int, company_id: ?int, branch_id: ?int}  $filters
     */
    public function customers(array $filters): array
    {
        $branches = Branch::query()
            ->join('companies', 'companies.id', '=', 'branches.company_id')
            ->join('customers', 'customers.id', '=', 'companies.customer_id')
            ->whereNull('companies.deleted_at')
            ->whereNull('customers.deleted_at')
            ->tap(fn (Builder $query) => $this->zoning->inZone($query, $filters['zone_id'], $filters['subzone_id']))
            ->orderBy('companies.name')->orderBy('branches.code')
            ->get(['branches.*', 'companies.name as company', 'companies.customer_id', 'customers.name as customer'])
            ->loadMorph('location', [City::class => ['department']]);

        $of_customer = $filters['customer_id'] ? $branches->where('customer_id', $filters['customer_id']) : collect();

        $shown = $branches
            ->when($filters['customer_id'], fn (Collection $list) => $list->where('customer_id', $filters['customer_id']))
            ->when($filters['company_id'], fn (Collection $list) => $list->where('company_id', $filters['company_id']))
            ->when($filters['branch_id'], fn (Collection $list) => $list->where('id', $filters['branch_id']));

        $located = $shown->filter(fn (Branch $branch) => $this->located($branch->latitude, $branch->longitude));

        return [
            'zones' => $this->zones(),
            'customers' => $branches->unique('customer_id')->sortBy('customer')->map(fn (Branch $branch) => ['id' => $branch->customer_id, 'name' => $branch->customer])->values(),
            'companies' => $of_customer->groupBy('company_id')->map(fn (Collection $list, int $company_id) => [
                'id' => $company_id,
                'name' => $list->first()->company,
                'branches' => $list->map(fn (Branch $branch) => [
                    'id' => $branch->id,
                    'code' => $branch->code,
                    'name' => $branch->name,
                    'city' => $branch->location?->name,
                    'located' => $this->located($branch->latitude, $branch->longitude),
                ])->values(),
            ])->values(),
            'cities' => $shown->groupBy(fn (Branch $branch) => $branch->location_type.'|'.$branch->location_id)->map(fn (Collection $list) => [
                'name' => $list->first()->location?->name,
                'department' => $list->first()->location instanceof City ? $list->first()->location->department?->name : null,
                'customers' => $list->unique('customer_id')->count(),
                'branches' => $list->count(),
                'located' => $list->filter(fn (Branch $branch) => $this->located($branch->latitude, $branch->longitude))->count(),
            ])->sortBy('name')->sortByDesc('customers')->values(),
            'summary' => [
                'customers' => $shown->unique('customer_id')->count(),
                'branches' => $shown->count(),
                'located' => $located->count(),
                'unlocated' => $shown->count() - $located->count(),
            ],
            'map' => $this->collection($located->map(fn (Branch $branch) => $this->point($branch->latitude, $branch->longitude, [
                'id' => $branch->id,
                'branch' => $branch->code.' - '.$branch->name,
                'address' => $branch->address,
                'city' => $branch->location?->name,
                'company_id' => $branch->company_id,
                'company' => $branch->company,
                'customer_id' => $branch->customer_id,
                'customer' => $branch->customer,
            ]))->all()),
        ];
    }

    /**
     * Visitas y recorrido de los vendedores (empleados con zonas) o de las mercaderistas (empleados con sucursales de clientes) entre dos fechas.
     * `options` son las personas que se pueden elegir y `employees` las que tienen algo que mostrar en esas fechas, cada una con su
     * historial de paso por día (`days`). El recorrido pasa por todos sus puntos GPS y por el inicio y el cierre de cada visita, en orden de hora.
     *
     * @param  array{zone_id: ?int, subzone_id: ?int, employee_id: ?int, from: string, to: string}  $filters
     */
    public function employees(bool $merchandisers, array $filters): array
    {
        $zone_id = $filters['zone_id'];
        $subzone_id = $filters['subzone_id'];

        $people = Employee::query()->with('person')
            ->when($merchandisers, fn (Builder $query) => $query->whereHas('branches', fn (Builder $branches) => $this->zoning->inZone($branches, $zone_id, $subzone_id)))
            ->when(! $merchandisers, fn (Builder $query) => $query->whereHas('zones', fn (Builder $zones) => $zones->when($zone_id, fn (Builder $zone) => $zone->where('subitems.id', $zone_id)))
                ->when($subzone_id, fn (Builder $sellers) => $sellers->whereHas('subzones', fn (Builder $subzones) => $subzones->where('subitems.id', $subzone_id))))
            ->get()
            ->map(fn (Employee $employee) => ['id' => $employee->id, 'name' => trim($employee->person?->names.' '.$employee->person?->last_names)])
            ->sortBy('name')->values();

        $ids = $people->pluck('id')->when($filters['employee_id'], fn (Collection $list) => $list->intersect([$filters['employee_id']]));

        $visits = Visit::query()->with(['visited', 'branch'])
            ->whereIn('employee_id', $ids)
            // Cuenta el día en que se inició, que puede no ser el programado
            ->whereRaw('COALESCE(DATE(started_at), scheduled_date) BETWEEN ? AND ?', [$filters['from'], $filters['to']])
            ->orderByRaw('COALESCE(started_at, scheduled_date)')->orderBy('id')
            ->get()
            ->loadMorph('visited', [Branch::class => ['company' => ['customer']], Company::class => ['customer']]);

        $features = [];
        $employees = [];

        foreach ($people->whereIn('id', $ids) as $person) {
            $own = $visits->where('employee_id', $person['id'])->values();
            $stops = $this->stops($own, $this->geolocations($person['id'], $filters['from'], $filters['to']));

            if ($own->isEmpty() && $stops->isEmpty()) {
                continue;
            }

            $unlocated = 0;

            foreach ($own as $visit) {
                $branch = $visit->visited instanceof Branch ? $visit->visited : null;
                $latitude = $visit->start_latitude ?? $branch?->latitude;
                $longitude = $visit->start_longitude ?? $branch?->longitude;

                if (! $this->located($latitude, $longitude)) {
                    $unlocated++;

                    continue;
                }

                $features[] = $this->point($latitude, $longitude, [
                    'id' => $visit->id,
                    'employee_id' => $visit->employee_id,
                    'status' => $visit->status,
                    'unscheduled' => $this->unscheduled($visit),
                    'scheduled_date' => $visit->scheduled_date?->format('Y-m-d'),
                    'started_at' => $visit->started_at?->format('Y-m-d H:i:s'),
                    'ended_at' => $visit->ended_at?->format('Y-m-d H:i:s'),
                    'minutes' => $this->minutes($visit),
                ] + $this->visited($visit));
            }

            foreach ($stops as $date => $day) {
                // Marcadores solo donde empezó y donde va (o terminó) el recorrido del día; los demás puntos GPS son la línea
                foreach (['start' => $day->first(), 'end' => $day->last()] as $kind => $stop) {
                    if ($day->count() > 1) {
                        $features[] = $this->point($stop['latitude'], $stop['longitude'], ['employee_id' => $person['id'], 'kind' => $kind, 'at' => $this->time($stop['at'])]);
                    }
                }

                foreach ($this->lines($day, $own) as [$points, $gap]) {
                    $features[] = $this->line(array_map(fn (array $stop) => [$stop['latitude'], $stop['longitude']], $points), [
                        'employee_id' => $person['id'],
                        'date' => $date,
                        'gap' => $gap,
                        'times' => array_map(fn (array $stop) => date('H:i', $stop['at']), $points),
                    ]);
                }
            }

            $employees[] = $person + [
                'visits' => $own->count(),
                'statuses' => $own->countBy('status'),
                'unscheduled' => $own->filter(fn (Visit $visit) => $this->unscheduled($visit))->count(),
                'unlocated' => $unlocated,
                'minutes' => $own->sum(fn (Visit $visit) => (int) $this->minutes($visit)),
                'days' => $this->days($stops, $own),
            ];
        }

        return [
            'zones' => $this->zones(),
            'options' => $people,
            'employees' => $employees,
            'summary' => [
                'visits' => $visits->count(),
                'unlocated' => array_sum(array_column($employees, 'unlocated')),
            ],
            'map' => $this->collection($features),
        ];
    }

    /**
     * Zonas con sus subzonas, para los filtros del mapa.
     */
    private function zones(): Collection
    {
        return Zone::with('subzones')->orderBy('name')->get()->map(fn (Zone $zone) => [
            'id' => $zone->id,
            'name' => $zone->name,
            'subzones' => $zone->subzones->sortBy('name')->map(fn ($subzone) => ['id' => $subzone->id, 'name' => $subzone->name])->values(),
        ]);
    }

    /**
     * Puntos GPS de una persona. Son miles por mes: se leen de a uno y sin modelos, para no agotar la memoria.
     */
    private function geolocations(int $employee_id, string $from, string $to): LazyCollection
    {
        return Geolocation::query()
            ->where('employee_id', $employee_id)
            ->whereBetween('recorded_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->orderBy('recorded_at')
            ->toBase()
            ->select(['latitude', 'longitude', 'recorded_at'])
            ->cursor();
    }

    private function time(int $at): string
    {
        return date('Y-m-d H:i:s', $at);
    }

    /**
     * Por dónde pasó una persona, por día y en orden de hora: sus puntos GPS y el inicio y el cierre de cada visita. `at` va en segundos.
     *
     * @return Collection<string, Collection<int, array{at: int, latitude: float, longitude: float, fixed: bool}>> Fecha => paradas
     */
    private function stops(Collection $visits, LazyCollection $geolocations): Collection
    {
        $stops = [];

        foreach ($visits as $visit) {
            $stops[] = ['at' => $visit->started_at?->getTimestamp(), 'latitude' => $visit->start_latitude, 'longitude' => $visit->start_longitude, 'fixed' => true];
            $stops[] = ['at' => $visit->ended_at?->getTimestamp(), 'latitude' => $visit->end_latitude, 'longitude' => $visit->end_longitude, 'fixed' => true];
        }

        $stops = array_filter($stops, fn (array $stop) => $stop['at'] && $this->located($stop['latitude'], $stop['longitude']));

        foreach ($geolocations as $geolocation) {
            $stops[] = ['at' => strtotime($geolocation->recorded_at), 'latitude' => (float) $geolocation->latitude, 'longitude' => (float) $geolocation->longitude, 'fixed' => false];
        }

        usort($stops, fn (array $a, array $b) => $a['at'] <=> $b['at']);

        return collect($stops)->groupBy(fn (array $stop) => date('Y-m-d', $stop['at']));
    }

    /**
     * Líneas del recorrido de un día, por todos sus puntos. Si pasan más de GAP_MINUTES sin ningún punto (y no estaba dentro de
     * una visita) el tramo sale aparte como «sin señal»: une los dos puntos, pero no se sabe por dónde pasó.
     *
     * @return array<int, array{0: array<int, array>, 1: bool}> Pares [paradas, sin señal]
     */
    private function lines(Collection $day, Collection $visits): array
    {
        $lines = [];
        $run = [];

        foreach ($day as $index => $stop) {
            if ($index && $this->gap($day[$index - 1], $stop, $visits)) {
                $lines[] = [$this->simplify($run), false];
                $lines[] = [[$day[$index - 1], $stop], true];
                $run = [];
            }

            $run[] = $stop;
        }

        $lines[] = [$this->simplify($run), false];

        return array_values(array_filter($lines, fn (array $line) => count($line[0]) > 1));
    }

    /**
     * Quita de una línea los puntos GPS que no cambian su forma (Douglas-Peucker): los que quedan a menos de TOLERANCE_METERS
     * de la recta entre sus vecinos conservados. El inicio y el cierre de las visitas se conservan siempre.
     */
    private function simplify(array $stops): array
    {
        $count = count($stops);

        if ($count < 3) {
            return $stops;
        }

        // Metros en un plano local: suficiente para distancias de calles
        $scale = cos(deg2rad($stops[0]['latitude']));
        $x = array_map(fn (array $stop) => $stop['longitude'] * 111320 * $scale, $stops);
        $y = array_map(fn (array $stop) => $stop['latitude'] * 110540, $stops);

        $keep = array_map(fn (array $stop) => $stop['fixed'], $stops);
        $keep[0] = $keep[$count - 1] = true;
        $anchors = array_keys(array_filter($keep));
        $pending = [];

        foreach ($anchors as $position => $anchor) {
            if ($position) {
                $pending[] = [$anchors[$position - 1], $anchor];
            }
        }

        while ($pending) {
            [$from, $to] = array_pop($pending);
            $length = hypot($x[$to] - $x[$from], $y[$to] - $y[$from]);
            $farthest = null;
            $most = self::TOLERANCE_METERS;

            for ($index = $from + 1; $index < $to; $index++) {
                $distance = $length > 0
                    ? abs(($x[$to] - $x[$from]) * ($y[$from] - $y[$index]) - ($x[$from] - $x[$index]) * ($y[$to] - $y[$from])) / $length
                    : hypot($x[$index] - $x[$from], $y[$index] - $y[$from]);

                if ($distance > $most) {
                    $most = $distance;
                    $farthest = $index;
                }
            }

            if ($farthest !== null) {
                $keep[$farthest] = true;
                $pending[] = [$from, $farthest];
                $pending[] = [$farthest, $to];
            }
        }

        return array_values(array_filter($stops, fn (int $index) => $keep[$index], ARRAY_FILTER_USE_KEY));
    }

    private function gap(array $from, array $to, Collection $visits): bool
    {
        $seconds = $to['at'] - $from['at'];

        return $seconds > self::GAP_MINUTES * 60
            && ! $visits->contains(fn (Visit $visit) => $visit->started_at && $visit->ended_at && $visit->started_at->getTimestamp() <= $from['at'] && $visit->ended_at->getTimestamp() >= $to['at']);
    }

    /**
     * Historial de paso por día: la salida del recorrido, cada visita (llegada, salida, tiempo y estado), los tramos entre ellas
     * y el último punto. Los puntos GPS no se listan uno por uno: se agrupan en los tramos. Cada renglón trae dónde ubicarlo en el mapa.
     */
    private function days(Collection $stops, Collection $visits): array
    {
        $dates = $stops->keys()->merge($visits->map(fn (Visit $visit) => ($visit->started_at ?? $visit->scheduled_date)->format('Y-m-d')))->unique()->sort()->values();

        return $dates->map(function (string $date) use ($stops, $visits) {
            $day = $stops->get($date, collect());
            $started = $visits->filter(fn (Visit $visit) => $visit->started_at?->format('Y-m-d') === $date)->sortBy('started_at')->values();
            $waiting = $visits->filter(fn (Visit $visit) => ! $visit->started_at && $visit->scheduled_date->format('Y-m-d') === $date);
            $events = [];
            $cursor = $day->first();

            if ($cursor) {
                $events[] = ['type' => 'start', 'from' => $this->time($cursor['at']), 'latitude' => $cursor['latitude'], 'longitude' => $cursor['longitude']];
            }

            foreach ($started as $visit) {
                $arrival = ['at' => $visit->started_at->getTimestamp(), 'latitude' => $visit->start_latitude, 'longitude' => $visit->start_longitude];

                if ($cursor && $this->located($arrival['latitude'], $arrival['longitude'])) {
                    $events[] = $this->transit($day, $cursor, $arrival, $visits);
                }

                $events[] = $this->visitEvent($visit, $visit->start_latitude, $visit->start_longitude);
                // Una visita sin cierre no corta el historial: sigue desde donde se inició
                $cursor = $visit->ended_at && $this->located($visit->end_latitude, $visit->end_longitude)
                    ? ['at' => $visit->ended_at->getTimestamp(), 'latitude' => $visit->end_latitude, 'longitude' => $visit->end_longitude]
                    : ($this->located($arrival['latitude'], $arrival['longitude']) ? $arrival : null);
            }

            $last = $day->last();

            if ($cursor && $last && $last['at'] > $cursor['at']) {
                $events[] = $this->transit($day, $cursor, $last, $visits);
                $events[] = ['type' => 'end', 'from' => $this->time($last['at']), 'latitude' => $last['latitude'], 'longitude' => $last['longitude']];
            }

            foreach ($waiting as $visit) {
                $branch = $visit->visited instanceof Branch ? $visit->visited : null;
                $events[] = $this->visitEvent($visit, $branch?->latitude, $branch?->longitude);
            }

            return ['date' => $date, 'events' => array_values(array_filter($events))];
        })->all();
    }

    /**
     * Tramo de paso entre dos momentos. Se ubica en el punto GPS de la mitad; `gap` son los minutos del hueco más largo sin señal, si lo hubo.
     */
    private function transit(Collection $day, array $from, array $to, Collection $visits): ?array
    {
        $between = $day->filter(fn (array $stop) => $stop['at'] > $from['at'] && $stop['at'] < $to['at'])->values();

        if ($between->isEmpty() && $to['at'] - $from['at'] < 60) {
            return null;
        }

        $path = collect([$from])->concat($between)->push($to);
        $gaps = $path->skip(1)->values()->map(fn (array $stop, int $index) => $this->gap($path[$index], $stop, $visits) ? (int) round(($stop['at'] - $path[$index]['at']) / 60) : 0);
        $middle = $between->isEmpty() ? $to : $between[intdiv($between->count(), 2)];

        return [
            'type' => 'transit',
            'from' => $this->time($from['at']),
            'to' => $this->time($to['at']),
            'minutes' => (int) round(($to['at'] - $from['at']) / 60),
            'gap' => $gaps->max() ?: null,
            'latitude' => $middle['latitude'],
            'longitude' => $middle['longitude'],
        ];
    }

    private function visitEvent(Visit $visit, ?float $latitude, ?float $longitude): array
    {
        return [
            'type' => 'visit',
            'id' => $visit->id,
            'status' => $visit->status,
            'unscheduled' => $this->unscheduled($visit),
            ...$this->visited($visit),
            'from' => $visit->started_at?->format('Y-m-d H:i:s'),
            'to' => $visit->ended_at?->format('Y-m-d H:i:s'),
            'minutes' => $this->minutes($visit),
            'latitude' => $latitude,
            'longitude' => $longitude,
        ];
    }

    /**
     * A quién se visita, con los niveles que tenga: cliente, razón social y sucursal («001 - NOMBRE»). Si la visita es a un
     * cliente o a una razón social, `detected` es la sucursal donde estaba al iniciarla, si se detectó.
     *
     * @return array{customer: ?string, company: ?string, branch: ?string, detected: ?string}
     */
    private function visited(Visit $visit): array
    {
        $visited = $visit->visited;
        $branch = $visited instanceof Branch ? $visited : null;
        $company = $branch ? $branch->company : ($visited instanceof Company ? $visited : null);
        $customer = $company ? $company->customer : ($visited instanceof Customer ? $visited : null);

        return [
            'customer' => $customer?->name,
            'company' => $company?->name,
            'branch' => $branch ? $branch->code.' - '.$branch->name : null,
            'detected' => ! $branch && $visit->branch ? $visit->branch->code.' - '.$visit->branch->name : null,
        ];
    }

    /**
     * Visita sin programar: se hizo sin estar en la agenda desde antes, es decir, se creó el mismo día en que se inició (o después).
     */
    private function unscheduled(Visit $visit): bool
    {
        return $visit->started_at !== null && $visit->created_at !== null && $visit->scheduled_date !== null
            && $visit->created_at->format('Y-m-d') >= $visit->scheduled_date->format('Y-m-d');
    }

    /**
     * Minutos que duró la visita; null si no se ha cerrado.
     */
    private function minutes(Visit $visit): ?int
    {
        return $visit->started_at && $visit->ended_at ? (int) round($visit->started_at->diffInSeconds($visit->ended_at) / 60) : null;
    }

    private function located(?float $latitude, ?float $longitude): bool
    {
        return $latitude !== null && $longitude !== null;
    }

    private function collection(array $features): array
    {
        return ['type' => 'FeatureCollection', 'features' => array_values($features)];
    }

    private function point(float $latitude, float $longitude, array $properties = []): array
    {
        return [
            'type' => 'Feature',
            'geometry' => ['type' => 'Point', 'coordinates' => [$longitude, $latitude]],
            'properties' => $properties,
        ];
    }

    /**
     * @param  array<int, array{0: float, 1: float}>  $points  Pares [latitud, longitud] en orden.
     */
    private function line(array $points, array $properties = []): array
    {
        return [
            'type' => 'Feature',
            'geometry' => ['type' => 'LineString', 'coordinates' => array_map(fn (array $point) => [round($point[1], 5), round($point[0], 5)], $points)],
            'properties' => $properties,
        ];
    }
}
