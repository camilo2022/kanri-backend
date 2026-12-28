<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\City;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Visit;
use App\Models\Zone;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Submódulo Mapas: dónde están los clientes y qué recorrido hicieron los vendedores y las mercaderistas.
 */
class MapTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private City $city;

    private Zone $zone;

    private int $customer_id;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->city = $this->city($this->department($this->country()));
        $this->zone = $this->make('Zone', ['name' => 'ZTEST ZONA MAPA', 'description' => 'ZTEST ZONA MAPA']);
        $this->zone->cities()->attach($this->city->id);
        $this->customer_id = $this->make('Customer', ['name' => 'ZTEST CLIENTE MAPA'])->id;

        $this->actingAs($this->makeUser(['geolocations.all']), 'sanctum');
    }

    private function branch(string $company, ?float $latitude = null, ?float $longitude = null, ?int $company_id = null): Branch
    {
        $this->sequence++;

        $company_id ??= $this->make('Company', [
            'customer_id' => $this->customer_id,
            'document_type_id' => $this->documentType('ZTEST NIT MAPA '.$this->sequence),
            'document' => '9007700'.$this->sequence,
            'name' => $company,
        ])->id;

        return $this->make('Branch', [
            'company_id' => $company_id, 'code' => str_pad((string) $this->sequence, 3, '0', STR_PAD_LEFT), 'name' => 'ZTEST SUCURSAL '.$this->sequence, 'address' => 'CALLE 1 # 2-3',
            'location_type' => City::class, 'location_id' => $this->city->id, 'latitude' => $latitude, 'longitude' => $longitude,
        ]);
    }

    private function visit(Employee $employee, Branch $branch, array $attributes): Visit
    {
        return $this->make('Visit', $attributes + [
            'employee_id' => $employee->id, 'visited_type' => Branch::class, 'visited_id' => $branch->id,
            'scheduled_date' => '2026-12-22', 'status' => Visit::PROGRAMMED, 'created_at' => '2026-12-20 10:00:00',
        ]);
    }

    private function query(array $filters = []): string
    {
        return '?'.http_build_query($filters + ['zone_id' => $this->zone->id]);
    }

    public function test_the_map_needs_its_permission(): void
    {
        $this->actingAs($this->makeUser([]), 'sanctum');

        $this->getJson('/api/maps/customers')->assertForbidden();
        $this->getJson('/api/maps/sellers?from=2026-12-22&to=2026-12-22')->assertForbidden();
        $this->getJson('/api/maps/merchandisers?from=2026-12-22&to=2026-12-22')->assertForbidden();
    }

    public function test_customers_show_located_branches_and_count_the_rest(): void
    {
        $located = $this->branch('ZTEST RAZON A', 7.8891, -72.4967);
        $this->branch('ZTEST RAZON A', null, null, $located->company_id);
        $this->branch('ZTEST RAZON B');

        $response = $this->getJson('/api/maps/customers'.$this->query())->assertOk()
            ->assertJsonPath('data.summary', ['customers' => 1, 'branches' => 3, 'located' => 1, 'unlocated' => 2])
            ->assertJsonCount(1, 'data.map.features')
            ->assertJsonPath('data.map.features.0.geometry.coordinates', [-72.4967, 7.8891])
            ->assertJsonPath('data.map.features.0.properties.customer', 'ZTEST CLIENTE MAPA')
            ->assertJsonPath('data.map.features.0.properties.company', 'ZTEST RAZON A')
            ->assertJsonPath('data.map.features.0.properties.branch', $located->code.' - '.$located->name)
            ->assertJsonPath('data.customers', [['id' => $this->customer_id, 'name' => 'ZTEST CLIENTE MAPA']])
            ->assertJsonPath('data.companies', [])
            ->assertJsonPath('data.cities.0.name', $this->city->name)
            ->assertJsonPath('data.cities.0.customers', 1)
            ->assertJsonPath('data.cities.0.branches', 3)
            ->assertJsonPath('data.cities.0.located', 1);

        $this->assertContains($this->zone->id, array_column($response->json('data.zones'), 'id'));
    }

    public function test_choosing_a_customer_lists_its_companies_and_the_cascade_narrows_the_map(): void
    {
        $a = $this->branch('ZTEST RAZON A', 7.8891, -72.4967);
        $b = $this->branch('ZTEST RAZON B', 7.9, -72.5);

        $this->getJson('/api/maps/customers'.$this->query(['customer_id' => $this->customer_id]))->assertOk()
            ->assertJsonCount(2, 'data.companies')
            ->assertJsonPath('data.companies.0.name', 'ZTEST RAZON A')
            ->assertJsonPath('data.companies.0.branches.0.id', $a->id)
            ->assertJsonPath('data.companies.0.branches.0.located', true)
            ->assertJsonCount(2, 'data.map.features');

        // La razón social acota el mapa, pero la lista del cliente sigue completa para poder cambiar
        $this->getJson('/api/maps/customers'.$this->query(['customer_id' => $this->customer_id, 'company_id' => $b->company_id]))->assertOk()
            ->assertJsonCount(2, 'data.companies')
            ->assertJsonCount(1, 'data.map.features')
            ->assertJsonPath('data.map.features.0.properties.id', $b->id);

        $this->getJson('/api/maps/customers'.$this->query(['customer_id' => $this->customer_id, 'branch_id' => $a->id]))->assertOk()
            ->assertJsonPath('data.summary.branches', 1)
            ->assertJsonPath('data.map.features.0.properties.id', $a->id);
    }

    public function test_the_zone_leaves_out_branches_of_other_cities(): void
    {
        $this->branch('ZTEST RAZON A', 7.8891, -72.4967);
        $other = $this->make('Zone', ['name' => 'ZTEST ZONA VACIA', 'description' => 'ZTEST ZONA VACIA']);

        $this->getJson('/api/maps/customers?zone_id='.$other->id)->assertOk()
            ->assertJsonPath('data.summary.branches', 0)
            ->assertJsonPath('data.customers', [])
            ->assertJsonCount(0, 'data.map.features');
    }

    public function test_sellers_show_each_visit_with_its_time_and_the_route_of_the_day(): void
    {
        $seller = $this->employee();
        $seller->zones()->attach($this->zone->id);
        $branch = $this->branch('ZTEST RAZON A', 7.8891, -72.4967);

        $scheduled = $this->visit($seller, $branch, [
            'status' => Visit::EFFECTIVE, 'started_at' => '2026-12-22 08:00:00', 'ended_at' => '2026-12-22 08:45:00',
            'start_latitude' => 7.889, 'start_longitude' => -72.4966, 'end_latitude' => 7.8892, 'end_longitude' => -72.4968,
        ]);
        $unscheduled = $this->visit($seller, $branch, [
            'status' => Visit::INEFFECTIVE, 'created_at' => '2026-12-22 09:55:00', 'started_at' => '2026-12-22 10:00:00', 'ended_at' => '2026-12-22 10:10:00',
            'start_latitude' => 7.9, 'start_longitude' => -72.5, 'end_latitude' => 7.9, 'end_longitude' => -72.5,
        ]);
        $pending = $this->visit($seller, $branch, []);
        $this->make('Geolocation', ['employee_id' => $seller->id, 'type' => 'Seguimiento', 'latitude' => 7.895, 'longitude' => -72.498, 'recorded_at' => '2026-12-22 09:00:00']);

        $response = $this->getJson('/api/maps/sellers'.$this->query(['from' => '2026-12-22', 'to' => '2026-12-22']))->assertOk()
            ->assertJsonPath('data.options.0.id', $seller->id)
            ->assertJsonPath('data.employees.0.id', $seller->id)
            ->assertJsonPath('data.employees.0.visits', 3)
            ->assertJsonPath('data.employees.0.statuses', [Visit::PROGRAMMED => 1, Visit::EFFECTIVE => 1, Visit::INEFFECTIVE => 1])
            ->assertJsonPath('data.employees.0.unscheduled', 1)
            ->assertJsonPath('data.employees.0.minutes', 55)
            ->assertJsonPath('data.summary', ['visits' => 3, 'unlocated' => 0]);

        $features = collect($response->json('data.map.features'));
        $points = $features->where('geometry.type', 'Point')->whereNotNull('properties.id')->keyBy('properties.id');
        $lines = $features->where('geometry.type', 'LineString')->values();

        $this->assertSame(45, $points[$scheduled->id]['properties']['minutes']);
        $this->assertFalse($points[$scheduled->id]['properties']['unscheduled']);
        $this->assertTrue($points[$unscheduled->id]['properties']['unscheduled']);
        // Sin iniciar, la visita se ubica en la sucursal que se va a visitar
        $this->assertSame([-72.4967, 7.8891], $points[$pending->id]['geometry']['coordinates']);
        $this->assertNull($points[$pending->id]['properties']['minutes']);

        // El recorrido pasa por el inicio y el cierre de cada visita y por el punto GPS, en orden de hora. Entre las 9:00 y las
        // 10:00 no hubo ningún punto: ese tramo sale aparte, como sin señal
        $this->assertCount(3, $lines);
        $this->assertSame(['employee_id' => $seller->id, 'date' => '2026-12-22', 'gap' => false, 'times' => ['08:00', '08:45', '09:00']], $lines[0]['properties']);
        $this->assertSame([[-72.4966, 7.889], [-72.4968, 7.8892], [-72.498, 7.895]], $lines[0]['geometry']['coordinates']);
        $this->assertSame(['employee_id' => $seller->id, 'date' => '2026-12-22', 'gap' => true, 'times' => ['09:00', '10:00']], $lines[1]['properties']);
        $this->assertSame([[-72.498, 7.895], [-72.5, 7.9]], $lines[1]['geometry']['coordinates']);
        $this->assertFalse($lines[2]['properties']['gap']);

        // Marcadores del recorrido solo donde empezó y donde terminó el día
        $this->assertSame(['start' => '2026-12-22 08:00:00', 'end' => '2026-12-22 10:10:00'], $features->whereNotNull('properties.kind')->pluck('properties.at', 'properties.kind')->all());

        // Historial del día: salida, cada visita con a quién se visitó, los tramos entre ellas y, al final, la que no se ha iniciado
        $response->assertJsonCount(1, 'data.employees.0.days')->assertJsonPath('data.employees.0.days.0.date', '2026-12-22');
        $events = $response->json('data.employees.0.days.0.events');

        $this->assertSame(['start', 'visit', 'transit', 'visit', 'visit'], array_column($events, 'type'));
        $this->assertSame('2026-12-22 08:00:00', $events[0]['from']);
        $this->assertSame([$scheduled->id, 'ZTEST CLIENTE MAPA', 'ZTEST RAZON A', $branch->code.' - '.$branch->name, 45], [$events[1]['id'], $events[1]['customer'], $events[1]['company'], $events[1]['branch'], $events[1]['minutes']]);
        $this->assertSame(['2026-12-22 08:45:00', '2026-12-22 10:00:00', 75, 60], [$events[2]['from'], $events[2]['to'], $events[2]['minutes'], $events[2]['gap']]);
        $this->assertSame([$unscheduled->id, Visit::INEFFECTIVE, true], [$events[3]['id'], $events[3]['status'], $events[3]['unscheduled']]);
        $this->assertSame([$pending->id, null], [$events[4]['id'], $events[4]['from']]);
    }

    public function test_a_visit_counts_the_day_it_started_and_an_open_one_does_not_cut_the_history(): void
    {
        $seller = $this->employee();
        $seller->zones()->attach($this->zone->id);
        $visit = $this->visit($seller, $this->branch('ZTEST RAZON A', 7.8891, -72.4967), [
            'scheduled_date' => '2026-12-24', 'status' => Visit::IN_PROGRESS, 'started_at' => '2026-12-22 08:00:00', 'start_latitude' => 7.889, 'start_longitude' => -72.4966,
        ]);
        $this->make('Geolocation', ['employee_id' => $seller->id, 'type' => 'Seguimiento', 'latitude' => 7.895, 'longitude' => -72.498, 'recorded_at' => '2026-12-22 08:15:00']);

        $response = $this->getJson('/api/maps/sellers'.$this->query(['from' => '2026-12-22', 'to' => '2026-12-22']))->assertOk()
            ->assertJsonPath('data.employees.0.visits', 1)
            ->assertJsonPath('data.employees.0.days.0.events.1.id', $visit->id);

        $this->assertSame(['start', 'visit', 'transit', 'end'], array_column($response->json('data.employees.0.days.0.events'), 'type'));
        $this->getJson('/api/maps/sellers'.$this->query(['from' => '2026-12-24', 'to' => '2026-12-24']))->assertOk()->assertJsonPath('data.employees', []);
    }

    public function test_a_visit_to_a_company_shows_the_levels_it_has_and_the_detected_branch(): void
    {
        $seller = $this->employee();
        $seller->zones()->attach($this->zone->id);
        $branch = $this->branch('ZTEST RAZON A', 7.8891, -72.4967);

        $this->make('Visit', [
            'employee_id' => $seller->id, 'visited_type' => Company::class, 'visited_id' => $branch->company_id, 'branch_id' => $branch->id,
            'scheduled_date' => '2026-12-22', 'status' => Visit::IN_PROGRESS, 'started_at' => '2026-12-22 08:00:00', 'start_latitude' => 7.889, 'start_longitude' => -72.4966,
        ]);

        $this->getJson('/api/maps/sellers'.$this->query(['from' => '2026-12-22', 'to' => '2026-12-22']))->assertOk()
            ->assertJsonPath('data.map.features.0.properties.customer', 'ZTEST CLIENTE MAPA')
            ->assertJsonPath('data.map.features.0.properties.company', 'ZTEST RAZON A')
            ->assertJsonPath('data.map.features.0.properties.branch', null)
            ->assertJsonPath('data.map.features.0.properties.detected', $branch->code.' - '.$branch->name);
    }

    public function test_sellers_are_the_employees_with_zones_and_merchandisers_the_ones_with_branches(): void
    {
        $seller = $this->employee();
        $seller->zones()->attach($this->zone->id);
        $merchandiser = $this->employee();
        $branch = $this->branch('ZTEST RAZON A');
        $merchandiser->branches()->attach($branch->id);
        $this->visit($merchandiser, $branch, []);

        $dates = ['from' => '2026-12-22', 'to' => '2026-12-22'];

        $this->getJson('/api/maps/sellers'.$this->query($dates))->assertOk()
            ->assertJsonPath('data.options', [['id' => $seller->id, 'name' => 'PERSONA PRUEBA APELLIDO PRUEBA']])
            ->assertJsonPath('data.employees', []);

        // La visita cuenta aunque no se pueda ubicar: la sucursal no tiene coordenadas y no se ha iniciado
        $this->getJson('/api/maps/merchandisers'.$this->query($dates))->assertOk()
            ->assertJsonPath('data.options.0.id', $merchandiser->id)
            ->assertJsonCount(1, 'data.options')
            ->assertJsonPath('data.employees.0.unlocated', 1)
            ->assertJsonPath('data.summary', ['visits' => 1, 'unlocated' => 1])
            ->assertJsonCount(0, 'data.map.features');

        $this->getJson('/api/maps/merchandisers'.$this->query($dates + ['employee_id' => $seller->id]))->assertOk()
            ->assertJsonPath('data.employees', []);
    }

    public function test_the_dates_are_required_and_cover_a_month_at_most(): void
    {
        $this->getJson('/api/maps/sellers')->assertStatus(422)->assertJsonValidationErrors(['from', 'to']);
        $this->getJson('/api/maps/sellers?from=2026-12-22&to=2026-12-21')->assertStatus(422)->assertJsonValidationErrors('to');
        $this->getJson('/api/maps/sellers?from=2026-12-01&to=2027-01-01')->assertStatus(422)->assertJsonValidationErrors('to');
        $this->getJson('/api/maps/sellers?from=2026-12-01&to=2026-12-31')->assertOk();
    }
}
