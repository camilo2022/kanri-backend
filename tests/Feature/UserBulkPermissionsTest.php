<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use OwenIt\Auditing\Models\Audit;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Asignar o quitar varios permisos de golpe (`permission_ids`) deja una sola entrada de permisos en el historial.
 */
class UserBulkPermissionsTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private function permissionAudits(User $user, string $event): int
    {
        return Audit::where('auditable_type', User::class)->where('auditable_id', $user->id)->where('event', $event)->where('tags', 'permission')->count();
    }

    public function test_bulk_assign_and_remove_leave_one_audit_each(): void
    {
        config(['audit.console' => true]);
        $user = $this->makeUser(['users.authorization.assign', 'users.authorization.remove']);
        $this->actingAs($user, 'sanctum');

        $ids = collect(range(1, 4))->map(fn ($n) => $this->make('Permission', ['name' => 'zt_bulk.'.$n, 'title' => 'ZTEST bulk '.$n, 'description' => 'ZTEST'])->id)->all();
        $attached = $this->permissionAudits($user, 'attach');
        $detached = $this->permissionAudits($user, 'detach');

        $this->postJson("/api/users/authorization/assign/{$user->id}", ['permission_ids' => $ids])->assertOk();

        $this->assertSame($attached + 1, $this->permissionAudits($user, 'attach'));
        $this->assertSame(4, $user->permissions()->whereIn('permissions.id', $ids)->count());

        $this->postJson("/api/users/authorization/remove/{$user->id}", ['permission_ids' => $ids])->assertOk();

        $this->assertSame($detached + 1, $this->permissionAudits($user, 'detach'));
        $this->assertSame(0, $user->permissions()->whereIn('permissions.id', $ids)->count());
    }

    public function test_a_single_permission_still_works_and_one_of_the_two_is_required(): void
    {
        $user = $this->makeUser(['users.authorization.assign']);
        $this->actingAs($user, 'sanctum');
        $permission = $this->make('Permission', ['name' => 'zt_bulk.solo', 'title' => 'ZTEST solo', 'description' => 'ZTEST']);

        $this->postJson("/api/users/authorization/assign/{$user->id}", [])->assertStatus(422)->assertJsonValidationErrors(['permission_id', 'permission_ids']);
        $this->postJson("/api/users/authorization/assign/{$user->id}", ['permission_id' => $permission->id])->assertOk();

        $this->assertTrue($user->permissions()->where('permissions.id', $permission->id)->exists());
    }
}
