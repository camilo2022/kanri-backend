<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Collection;
use App\Models\Company;
use App\Models\Country;
use App\Models\Customer;
use App\Models\Report;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\ReportSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Agenda de visitas del vendedor y de la mercaderista, y su reporte por correría.
 */
class VisitTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private Country $country;

    protected function setUp(): void
    {
        parent::setUp();

        $this->country = $this->country();
    }

    private function branch(string $code): Branch
    {
        $customer = $this->make('Customer', ['name' => 'ZTEST CLIENTE '.$code]);
        $company = $this->make('Company', ['customer_id' => $customer->id, 'document_type_id' => $this->documentType('ZTEST NIT '.$code), 'document' => '90012345'.$code, 'name' => 'ZTEST RAZON '.$code]);

        return $this->make('Branch', [
            'company_id' => $company->id, 'code' => $code, 'name' => 'ZTEST SUCURSAL '.$code, 'address' => 'CALLE 1 # 2-3',
            'location_type' => Country::class, 'location_id' => $this->country->id,
        ]);
    }

    private function employeeUser(bool $seller): User
    {
        $user = $this->makeUser(['visits.all.seller', 'visits.store.seller', 'visits.delete.seller']);
        $user->employee_id = $this->employee()->id;
        $user->save();

        if ($seller) {
            $user->employee->zones()->attach($this->catalog('Zone', 'ZTEST ZONA '.$user->id));
        }

        return $user;
    }

    private function schedule(User $user, string $type, int $id)
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/visits/store', ['visited_type' => $type, 'visited_id' => $id, 'scheduled_date' => now()->toDateString()]);
    }

    public function test_a_seller_schedules_for_themselves_and_only_sees_their_own_visits(): void
    {
        $branch = $this->branch('1');
        $seller = $this->employeeUser(true);
        $other = $this->employeeUser(true);

        $this->schedule($seller, Customer::class, $branch->company->customer_id)->assertCreated()->assertJsonPath('data.visit.employee_id', $seller->employee_id);
        $this->schedule($seller, Company::class, $branch->company_id)->assertCreated();
        $this->schedule($other, Branch::class, $branch->id)->assertCreated();

        $this->actingAs($seller, 'sanctum')->getJson('/api/visits/all')->assertOk()->assertJsonCount(2, 'data.visits');
        $this->actingAs($seller, 'sanctum')->getJson('/api/visits/all?search=RAZON 1')->assertOk()->assertJsonCount(1, 'data.visits');
        // El nombre del cliente también trae las visitas a sus razones sociales
        $this->actingAs($seller, 'sanctum')->getJson('/api/visits/all?search=ZTEST CLIENTE 1')->assertOk()->assertJsonCount(2, 'data.visits');
        $this->actingAs($seller, 'sanctum')->getJson('/api/visits/options')->assertOk()->assertJsonPath('data.visited_types', ['customer', 'company', 'branch']);
    }

    public function test_a_merchandiser_only_visits_their_assigned_branches(): void
    {
        $own = $this->branch('2');
        $foreign = $this->branch('3');
        $merchandiser = $this->employeeUser(false);
        $merchandiser->employee->branches()->attach($own->id);

        $this->actingAs($merchandiser, 'sanctum')->getJson('/api/visits/options')->assertOk()
            ->assertJsonPath('data.visited_types', ['branch'])
            ->assertJsonCount(1, 'data.customers')
            ->assertJsonPath('data.customers.0.companies.0.branches.0.id', $own->id);

        $this->schedule($merchandiser, Branch::class, $own->id)->assertCreated();
        $this->schedule($merchandiser, Branch::class, $foreign->id)->assertStatus(422)->assertJsonValidationErrors('visited_id');
        $this->schedule($merchandiser, Company::class, $own->company_id)->assertStatus(422)->assertJsonValidationErrors('visited_type');
    }

    public function test_the_visits_report_permission_loads_its_filters(): void
    {
        $seller = $this->employee();
        $zone = $this->make('Zone', ['name' => 'ZTEST ZONA FILTRO', 'description' => 'ZTEST ZONA FILTRO']);
        $subzone = $this->make('Subzone', ['name' => 'ZTEST SUBZONA FILTRO', 'description' => 'ZTEST SUBZONA FILTRO']);
        $zone->subzones()->attach($subzone->id);
        $seller->zones()->attach($zone->id);
        $other = $this->employee();
        $this->actingAs($this->makeUser(['reports.view.visits', 'subzones.all']), 'sanctum');

        foreach (['collections', 'customers', 'customers/companies', 'customers/companies/branches'] as $list) {
            $this->getJson('/api/'.$list.'/all?per_page=1')->assertOk();
        }

        $ids = array_column($this->getJson('/api/employees/all?commercial=1')->assertOk()->json('data.employees'), 'id');
        $this->assertContains($seller->id, $ids);
        $this->assertNotContains($other->id, $ids);
        $this->getJson('/api/zones/subzones/all/'.$zone->id)->assertOk()->assertJsonPath('data.subzones.0.id', $subzone->id)->assertJsonCount(1, 'data.subzones');
    }

    public function test_cancelling_a_visit_keeps_it_in_the_list(): void
    {
        $seller = $this->employeeUser(true);
        $id = $this->schedule($seller, Branch::class, $this->branch('4')->id)->json('data.visit.id');

        $this->actingAs($seller, 'sanctum')->deleteJson("/api/visits/delete/$id")->assertOk();
        $this->actingAs($seller, 'sanctum')->getJson('/api/visits/all')->assertOk()->assertJsonPath('data.visits.0.status', Visit::CANCELLED);
        $this->actingAs($seller, 'sanctum')->deleteJson("/api/visits/delete/$id")->assertStatus(422);
    }

    public function test_the_report_requires_the_collection_and_a_customer_brings_its_companies_and_branches(): void
    {
        $this->seed(ReportSeeder::class);
        $report = Report::where('name', 'REPORTE DE VISITAS')->first();
        $branch = $this->branch('5');
        $seller = $this->employeeUser(true);
        $this->schedule($seller, Customer::class, $branch->company->customer_id);
        $this->schedule($seller, Company::class, $branch->company_id);
        $this->schedule($seller, Branch::class, $branch->id);
        $collection = $this->make('Collection', ['name' => 'ZTEST CORRERIA', 'settings' => ['code' => 'ZT', 'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addDay()->toDateString()]]);
        $past = $this->make('Collection', ['name' => 'ZTEST ANTERIOR', 'settings' => ['code' => 'ZU', 'start_date' => '2020-01-01', 'end_date' => '2020-02-01']]);
        $viewer = $this->makeUser(['reports.view.visits']);
        $total = fn (array $filters) => $this->actingAs($viewer, 'sanctum')->postJson("/api/reports/{$report->id}/generate", [
            'model' => Visit::class, 'filters' => $filters, 'fields' => [['label' => 'Estado', 'data_key' => 'status']], 'page' => 1,
        ]);
        $own = [Collection::class => [$collection->id], 'App\Models\Employee' => [$seller->employee_id]];

        $total([])->assertStatus(422);
        $total($own)->assertOk()->assertJsonPath('data.pagination.total', 3);
        $total([Collection::class => [$past->id]] + $own)->assertOk()->assertJsonPath('data.pagination.total', 0);
        $total($own + [Customer::class => [$branch->company->customer_id]])->assertOk()->assertJsonPath('data.pagination.total', 3);
        $total($own + [Company::class => [$branch->company_id]])->assertOk()->assertJsonPath('data.pagination.total', 2);
        $total($own + [Branch::class => [$branch->id]])->assertOk()->assertJsonPath('data.pagination.total', 1);
    }
}
