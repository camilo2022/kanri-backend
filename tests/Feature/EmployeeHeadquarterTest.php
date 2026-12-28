<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Enterprise;
use App\Models\Country;
use App\Models\Headquarter;
use App\Models\Subzone;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Acceso del empleado a sedes.
 */
class EmployeeHeadquarterTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private Country $country;

    private Enterprise $enterprise;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        $this->country = $this->country();
        $this->enterprise = $this->make('Enterprise', [
            'document_type_id' => $this->documentType('ZTEST NIT'),
            'document' => '900123456',
            'name' => 'ZTEST ORGANIZACION',
            'country_id' => $this->country->id,
            'legal_representative_id' => $this->person()->id,
            'address' => 'CALLE 10 # 5-20',
            'neighborhood' => 'CENTRO',
            'phone_country_id' => $this->country->id,
            'phone' => '3104567812',
        ]);
    }

    private function headquarter(string $code, string $name): Headquarter
    {
        return $this->make('Headquarter', [
            'enterprise_id' => $this->enterprise->id,
            'code' => $code,
            'name' => $name,
            'location_type' => Country::class,
            'location_id' => $this->country->id,
            'address' => 'CARRERA 1 # 2-3',
            'neighborhood' => 'NORTE',
            'phone_country_id' => $this->country->id,
            'phone' => '3001112233',
        ]);
    }

    private function userWithEmployee(array $permissions = []): User
    {
        $user = $this->makeUser($permissions);
        $user->employee_id = $this->employee()->id;
        $user->save();

        return $user;
    }

    private function admin(): User
    {
        return $this->makeUser(['employees.headquarter.assign', 'employees.headquarter.remove']);
    }

    /**
     * Da acceso con un administrador y deja la sesión iniciada con el usuario.
     *
     * @param  array<int, Headquarter>  $headquarters
     */
    private function giveAccess(User $user, array $headquarters): void
    {
        $this->actingAs($this->admin(), 'sanctum');

        foreach ($headquarters as $headquarter) {
            $this->postJson("/api/employees/headquarter/assign/{$user->employee_id}", ['headquarter_id' => $headquarter->id])->assertOk();
        }

        $this->actingAs($user, 'sanctum');
    }

    // ---------------- Asignar y quitar ----------------

    public function test_headquarters_are_assigned_to_an_employee(): void
    {
        $n = $this->headquarter('N', 'ZTEST NACIONAL');
        $m = $this->headquarter('M', 'ZTEST MEDELLIN');
        $user = $this->userWithEmployee();

        $this->giveAccess($user, [$n, $m]);

        $this->assertEqualsCanonicalizing([$n->id, $m->id], $user->employee->headquarters()->pluck('headquarters.id')->all());
    }

    public function test_a_zone_with_subzones_needs_its_subzone(): void
    {
        $headquarter = $this->headquarter('N', 'ZTEST NACIONAL');
        $zone = $this->make('Zone', ['name' => 'ZTEST ZONA', 'settings' => (object) ['subzones' => true]]);
        $subzone = $this->make('Subzone', ['name' => 'ZTEST SUBZONA']);
        $zone->subzones()->attach($subzone->id);
        $headquarter->zones()->attach($zone->id);
        $headquarter->subzones()->attach($subzone->id);

        $user = $this->userWithEmployee();
        $this->giveAccess($user, [$headquarter]);
        $this->actingAs($this->makeUser(['employees.zoning.assign']), 'sanctum');
        $uri = "/api/employees/zoning/assign/{$user->employee_id}";

        $this->postJson($uri, ['model_type' => Zone::class, 'model_id' => $zone->id])->assertStatus(422)->assertJsonValidationErrors('model_id');
        $this->postJson($uri, ['model_type' => Subzone::class, 'model_id' => $subzone->id])->assertOk();

        $this->assertSame([$zone->id], $user->employee->zones()->pluck('subitems.id')->all());
        $this->assertSame([$subzone->id], $user->employee->subzones()->pluck('subitems.id')->all());
    }

    public function test_assigning_again_does_not_duplicate(): void
    {
        $n = $this->headquarter('N', 'ZTEST NACIONAL');
        $m = $this->headquarter('M', 'ZTEST MEDELLIN');
        $user = $this->userWithEmployee();

        $this->giveAccess($user, [$n]);
        $this->giveAccess($user, [$n, $m]);

        $this->assertSame(2, $user->employee->headquarters()->count());
        $this->assertSame(2, \DB::table('model_has_headquarters')->where('model_id', $user->employee_id)->where('model_type', Employee::class)->count());
    }

    public function test_a_deleted_headquarter_cannot_be_assigned(): void
    {
        $n = $this->headquarter('N', 'ZTEST NACIONAL');
        $n->delete();
        $user = $this->userWithEmployee();
        $this->actingAs($this->admin(), 'sanctum');

        $this->postJson("/api/employees/headquarter/assign/{$user->employee_id}", ['headquarter_id' => $n->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('headquarter_id');
    }

    public function test_headquarters_are_removed(): void
    {
        $n = $this->headquarter('N', 'ZTEST NACIONAL');
        $m = $this->headquarter('M', 'ZTEST MEDELLIN');
        $user = $this->userWithEmployee();
        $this->giveAccess($user, [$n, $m]);
        $this->actingAs($this->admin(), 'sanctum');

        $this->postJson("/api/employees/headquarter/remove/{$user->employee_id}", ['headquarter_id' => $n->id])->assertOk();

        $this->assertSame([$m->id], $user->employee->headquarters()->pluck('headquarters.id')->all());
    }

    public function test_only_headquarters_the_user_has_can_be_removed(): void
    {
        $n = $this->headquarter('N', 'ZTEST NACIONAL');
        $m = $this->headquarter('M', 'ZTEST MEDELLIN');
        $user = $this->userWithEmployee();
        $this->giveAccess($user, [$n]);
        $this->actingAs($this->admin(), 'sanctum');

        $this->postJson("/api/employees/headquarter/remove/{$user->employee_id}", ['headquarter_id' => $m->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('headquarter_id');
    }

    public function test_without_the_permission_headquarters_cannot_be_assigned(): void
    {
        $n = $this->headquarter('N', 'ZTEST NACIONAL');
        $user = $this->userWithEmployee();
        $this->actingAs($this->makeUser(['users.all']), 'sanctum');

        $this->postJson("/api/employees/headquarter/assign/{$user->employee_id}", ['headquarter_id' => $n->id])->assertForbidden();
    }

    public function test_the_headquarters_of_the_user_come_with_the_auth_user(): void
    {
        $n = $this->headquarter('N', 'ZTEST NACIONAL');
        $user = $this->userWithEmployee();
        $this->giveAccess($user, [$n]);

        $response = $this->getJson('/api/auth/user')->assertOk();

        $this->assertSame([$n->id], array_column($response->json('data.user.employee.headquarters'), 'id'));
    }

}
