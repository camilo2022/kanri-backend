<?php

namespace Tests\Feature;

use App\Models\Role;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use OwenIt\Auditing\Models\Audit;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Los permisos asignados fuera de la aplicación (scripts SQL) no disparan el evento de Spatie: el comando los anota en el historial del rol.
 */
class SyncRolePermissionAuditsTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    public function test_permissions_attached_without_the_event_are_noted_once_as_system(): void
    {
        $role = $this->make('Role', ['name' => 'zt_rol_sync', 'title' => 'ZTEST ROL SYNC', 'description' => 'ZTEST DESCRIPCION SYNC']);
        $first = $this->make('Permission', ['name' => 'zt_rol_sync.uno', 'title' => 'ZTEST UNO', 'description' => 'ZTEST DESCRIPCION UNO']);
        $second = $this->make('Permission', ['name' => 'zt_rol_sync.dos', 'title' => 'ZTEST DOS', 'description' => 'ZTEST DESCRIPCION DOS']);
        $role->givePermissionTo($first);
        $role->permissions()->attach($second->id);

        $this->artisan('audits:sync-role-permissions')->assertSuccessful();
        $this->assertSame(1, Audit::where('auditable_type', Role::class)->where('auditable_id', $role->id)->where('tags', 'permission')->count());

        $this->artisan('audits:sync-role-permissions', ['--apply' => true])->assertSuccessful();

        $audit = Audit::where('auditable_type', Role::class)->where('auditable_id', $role->id)->where('tags', 'permission')->latest('id')->first();
        $this->assertSame('system', $audit->origin);
        $this->assertSame('attach', $audit->event);
        $this->assertCount(1, $audit->old_values['permissions']);
        $this->assertCount(2, $audit->new_values['permissions']);

        $this->artisan('audits:sync-role-permissions', ['--apply' => true])->assertSuccessful();
        $this->assertSame(2, Audit::where('auditable_type', Role::class)->where('auditable_id', $role->id)->where('tags', 'permission')->count());
    }
}
