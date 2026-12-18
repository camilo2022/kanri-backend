<?php

namespace Tests\Feature;

use App\Models\Enterprise;
use App\Models\Country;
use App\Models\Headquarter;
use App\Models\User;
use App\Services\ActiveHeadquarter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Acceso del usuario a sedes y sede activa de la petición (cabecera X-Kanri-Headquarter).
 */
class UserHeadquarterTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private Country $country;

    private Enterprise $enterprise;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        // Ruta de prueba: responde con la sede que dejó el middleware ResolveHeadquarter
        Route::middleware(['api', 'auth:sanctum', 'headquarter'])->get('/api/ztest/active-headquarter', fn () => response()->json([
            'headquarter_id' => app(ActiveHeadquarter::class)->id(),
            'all' => app(ActiveHeadquarter::class)->all(),
        ]));

        $this->country = $this->country();
        $this->enterprise = $this->make('Enterprise', [
            'document_type_id' => $this->documentType('ZTEST NIT'),
            'document' => '900123456',
            'name' => 'ZTEST ORGANIZACION',
            'country_id' => $this->country->id,
            'legal_representative_id' => $this->person()->id,
            'address' => 'CALLE 10 # 5-20',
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
            'phone_country_id' => $this->country->id,
            'phone' => '3001112233',
        ]);
    }

    private function admin(): User
    {
        return $this->makeUser(['users.headquarter.assign', 'users.headquarter.remove']);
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
            $this->postJson("/api/users/headquarter/assign/{$user->id}", ['headquarter_id' => $headquarter->id])->assertOk();
        }

        $this->actingAs($user, 'sanctum');
    }

    // ---------------- Asignar y quitar ----------------

    public function test_headquarters_are_assigned_to_a_user(): void
    {
        $n = $this->headquarter('N', 'ZTEST NACIONAL');
        $m = $this->headquarter('M', 'ZTEST MEDELLIN');
        $user = $this->makeUser();

        $this->giveAccess($user, [$n, $m]);

        $this->assertEqualsCanonicalizing([$n->id, $m->id], $user->headquarters()->pluck('headquarters.id')->all());
    }

    public function test_assigning_again_does_not_duplicate(): void
    {
        $n = $this->headquarter('N', 'ZTEST NACIONAL');
        $m = $this->headquarter('M', 'ZTEST MEDELLIN');
        $user = $this->makeUser();

        $this->giveAccess($user, [$n]);
        $this->giveAccess($user, [$n, $m]);

        $this->assertSame(2, $user->headquarters()->count());
        $this->assertSame(2, \DB::table('model_has_headquarters')->where('model_id', $user->id)->where('model_type', User::class)->count());
    }

    public function test_a_deleted_headquarter_cannot_be_assigned(): void
    {
        $n = $this->headquarter('N', 'ZTEST NACIONAL');
        $n->delete();
        $user = $this->makeUser();
        $this->actingAs($this->admin(), 'sanctum');

        $this->postJson("/api/users/headquarter/assign/{$user->id}", ['headquarter_id' => $n->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('headquarter_id');
    }

    public function test_headquarters_are_removed(): void
    {
        $n = $this->headquarter('N', 'ZTEST NACIONAL');
        $m = $this->headquarter('M', 'ZTEST MEDELLIN');
        $user = $this->makeUser();
        $this->giveAccess($user, [$n, $m]);
        $this->actingAs($this->admin(), 'sanctum');

        $this->postJson("/api/users/headquarter/remove/{$user->id}", ['headquarter_id' => $n->id])->assertOk();

        $this->assertSame([$m->id], $user->headquarters()->pluck('headquarters.id')->all());
    }

    public function test_only_headquarters_the_user_has_can_be_removed(): void
    {
        $n = $this->headquarter('N', 'ZTEST NACIONAL');
        $m = $this->headquarter('M', 'ZTEST MEDELLIN');
        $user = $this->makeUser();
        $this->giveAccess($user, [$n]);
        $this->actingAs($this->admin(), 'sanctum');

        $this->postJson("/api/users/headquarter/remove/{$user->id}", ['headquarter_id' => $m->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('headquarter_id');
    }

    public function test_without_the_permission_headquarters_cannot_be_assigned(): void
    {
        $n = $this->headquarter('N', 'ZTEST NACIONAL');
        $user = $this->makeUser();
        $this->actingAs($this->makeUser(['users.all']), 'sanctum');

        $this->postJson("/api/users/headquarter/assign/{$user->id}", ['headquarter_id' => $n->id])->assertForbidden();
    }

    public function test_the_headquarters_of_the_user_come_with_the_auth_user(): void
    {
        $n = $this->headquarter('N', 'ZTEST NACIONAL');
        $user = $this->makeUser();
        $this->giveAccess($user, [$n]);

        $response = $this->getJson('/api/auth/user')->assertOk();

        $this->assertSame([$n->id], array_column($response->json('data.user.headquarters'), 'id'));
    }

    // ---------------- Sede activa ----------------

    public function test_a_user_with_one_headquarter_works_in_it_without_the_header(): void
    {
        $n = $this->headquarter('N', 'ZTEST NACIONAL');
        $user = $this->makeUser();
        $this->giveAccess($user, [$n]);

        $this->getJson('/api/ztest/active-headquarter')
            ->assertOk()
            ->assertJsonPath('headquarter_id', $n->id);
    }

    public function test_a_user_with_several_headquarters_must_say_which_one(): void
    {
        $n = $this->headquarter('N', 'ZTEST NACIONAL');
        $m = $this->headquarter('M', 'ZTEST MEDELLIN');
        $user = $this->makeUser();
        $this->giveAccess($user, [$n, $m]);

        $this->getJson('/api/ztest/active-headquarter')->assertStatus(422);
    }

    public function test_the_header_chooses_among_the_headquarters_of_the_user(): void
    {
        $n = $this->headquarter('N', 'ZTEST NACIONAL');
        $m = $this->headquarter('M', 'ZTEST MEDELLIN');
        $user = $this->makeUser();
        $this->giveAccess($user, [$n, $m]);

        $this->getJson('/api/ztest/active-headquarter', ['X-Kanri-Headquarter' => (string) $m->id])
            ->assertOk()
            ->assertJsonPath('headquarter_id', $m->id);
    }

    public function test_a_headquarter_that_is_not_of_the_user_is_forbidden(): void
    {
        $n = $this->headquarter('N', 'ZTEST NACIONAL');
        $m = $this->headquarter('M', 'ZTEST MEDELLIN');
        $user = $this->makeUser();
        $this->giveAccess($user, [$n]);

        $this->getJson('/api/ztest/active-headquarter', ['X-Kanri-Headquarter' => (string) $m->id])->assertForbidden();
        $this->getJson('/api/ztest/active-headquarter', ['X-Kanri-Headquarter' => 'abc'])->assertForbidden();
    }

    public function test_a_user_without_headquarters_is_told_so(): void
    {
        $this->actingAs($this->makeUser(), 'sanctum');

        $this->getJson('/api/ztest/active-headquarter')->assertStatus(422);
    }

    public function test_all_headquarters_need_the_special_permission(): void
    {
        $n = $this->headquarter('N', 'ZTEST NACIONAL');
        $user = $this->makeUser();
        $this->giveAccess($user, [$n]);

        $this->getJson('/api/ztest/active-headquarter', ['X-Kanri-Headquarter' => 'all'])->assertForbidden();

        $user->givePermissionTo('headquarters.all_access');

        $this->getJson('/api/ztest/active-headquarter', ['X-Kanri-Headquarter' => 'all'])
            ->assertOk()
            ->assertJsonPath('all', true)
            ->assertJsonPath('headquarter_id', null);
    }
}
