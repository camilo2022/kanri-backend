<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use OwenIt\Auditing\Models\Audit;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Sincronizar roles o permisos sin que cambie nada no deja entradas en el historial; un cambio real sí.
 */
class RoleAndPermissionAuditTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private function audits(int $user_id)
    {
        return Audit::where('auditable_type', User::class)->where('auditable_id', $user_id)->whereIn('event', ['attach', 'detach']);
    }

    public function test_syncing_empty_lists_does_not_leave_audits(): void
    {
        config(['audit.console' => true]);
        $user = $this->makeUser([]);
        $before = $this->audits($user->id)->count();

        $user->syncRoles([]);
        $user->syncPermissions([]);

        $this->assertSame($before, $this->audits($user->id)->count());
    }

    public function test_a_real_change_is_audited(): void
    {
        config(['audit.console' => true]);
        $user = $this->makeUser([]);
        $permission = $this->make('Permission', ['name' => 'zt_audit.cambio', 'title' => 'ZTEST audit', 'description' => 'ZTEST audit']);
        $before = $this->audits($user->id)->count();

        $user->givePermissionTo($permission);

        $this->assertGreaterThan($before, $this->audits($user->id)->count());
    }
}
