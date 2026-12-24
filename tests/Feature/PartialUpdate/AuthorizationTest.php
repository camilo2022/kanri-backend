<?php

namespace Tests\Feature\PartialUpdate;

use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Submodule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Roles, permisos y submódulos: edición enviando solo lo que cambia. El nombre técnico de un permiso (y el de los roles que el
 * código busca por nombre) no se cambia, y al guardar un rol o un permiso se vacía solo la caché de permisos de spatie.
 */
class AuthorizationTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private Role $role;

    private Role $other_role;

    private Permission $permission;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        $this->role = $this->make('Role', ['name' => 'zt_rol_uno', 'title' => 'ZTEST ROL UNO', 'description' => 'ZTEST DESCRIPCION UNO']);
        $this->other_role = $this->make('Role', ['name' => 'zt_rol_dos', 'title' => 'ZTEST ROL DOS', 'description' => 'ZTEST DESCRIPCION DOS']);
        $this->permission = $this->make('Permission', ['name' => 'zt_rol_uno.accion', 'title' => 'ZTEST PERMISO UNO', 'description' => 'ZTEST PERMISO DESCRIPCION UNO']);
        $this->permission->syncRoles($this->role->id);
    }

    private function attributes($record): array
    {
        $attributes = $record->fresh()->getAttributes();
        unset($attributes['updated_at']);

        return $attributes;
    }

    private function changedKeys(array $before, $record): array
    {
        return array_keys(array_diff_assoc($this->attributes($record), $before));
    }

    private function edit(string $entity, $record, array $data)
    {
        return $this->putJson($this->updateUri($entity, $record), $data);
    }

    private function permissionCache(): string
    {
        return config('permission.cache.key');
    }

    public function test_each_role_field_changes_alone(): void
    {
        $this->actingAsUpdater('Role');

        foreach ([['title', 'ZTEST ROL NUEVO'], ['description', 'ZTEST DESCRIPCION NUEVA']] as [$field, $value]) {
            $before = $this->attributes($this->role);

            $this->edit('Role', $this->role, [$field => $value])->assertOk();

            $this->assertSame([$field], $this->changedKeys($before, $this->role), "Rol: al enviar solo {$field}");
        }
    }

    public function test_role_uniques_empty_and_unchanged_bodies(): void
    {
        $this->actingAsUpdater('Role');

        $this->edit('Role', $this->role, ['name' => 'zt_rol_dos'])->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->edit('Role', $this->role, ['title' => 'ZTEST ROL DOS'])->assertStatus(422)->assertJsonValidationErrors(['title']);
        $this->edit('Role', $this->role, ['title' => ''])->assertStatus(422)->assertJsonValidationErrors(['title']);
        $this->edit('Role', $this->role, [])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->edit('Role', $this->role, ['name' => 'zt_rol_uno', 'title' => 'ZTEST ROL UNO'])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
        $this->edit('Role', $this->role, ['name' => 'zt_rol_uno', 'title' => 'ZTEST ROL OTRO'])->assertOk();
    }

    public function test_the_technical_name_of_any_role_cannot_change(): void
    {
        $this->actingAsUpdater('Role');
        $assistant = Role::where('name', 'assistant')->firstOrFail();

        $this->edit('Role', $assistant, ['name' => 'otro_nombre'])->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'El nombre técnico de un rol no se puede cambiar; edita el título o la descripción.');
        $this->edit('Role', $this->role, ['name' => 'zt_rol_renombrado'])->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'El nombre técnico de un rol no se puede cambiar; edita el título o la descripción.');
        $this->assertSame('zt_rol_uno', $this->role->fresh()->name);
        $this->edit('Role', $assistant, ['title' => 'ZTEST TITULO ASISTENTE', 'name' => 'assistant'])->assertOk();

        $this->assertSame('assistant', $assistant->fresh()->name);
        $this->assertSame('ZTEST TITULO ASISTENTE', $assistant->fresh()->title);
    }

    public function test_saving_a_role_empties_only_the_permission_cache(): void
    {
        $this->actingAsUpdater('Role');
        app(PermissionRegistrar::class)->getPermissions();
        Cache::put('ztest_otra_cache', 'intacta');
        $this->assertTrue(Cache::has($this->permissionCache()));

        $this->edit('Role', $this->role, ['title' => 'ZTEST ROL RETITULADO'])->assertOk();

        $this->assertFalse(Cache::has($this->permissionCache()));
        $this->assertSame('intacta', Cache::get('ztest_otra_cache'));
    }

    public function test_permission_title_and_description_change_alone_and_the_role_stays(): void
    {
        $this->actingAsUpdater('Permission');

        foreach ([['title', 'ZTEST PERMISO NUEVO'], ['description', 'ZTEST PERMISO DESCRIPCION NUEVA']] as [$field, $value]) {
            $before = $this->attributes($this->permission);

            $this->edit('Permission', $this->permission, [$field => $value])->assertOk();

            $this->assertSame([$field], $this->changedKeys($before, $this->permission), "Permiso: al enviar solo {$field}");
            $this->assertSame([$this->role->id], $this->permission->roles()->pluck('roles.id')->all());
        }
    }

    public function test_the_technical_name_of_a_permission_cannot_change(): void
    {
        $this->actingAsUpdater('Permission');

        $this->edit('Permission', $this->permission, ['name' => 'zt_rol_uno.otra'])->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'El nombre técnico de un permiso no se puede cambiar; edita el título o la descripción.');
        $this->edit('Permission', $this->permission, ['name' => 'zt_rol_uno.accion', 'title' => 'ZTEST PERMISO CON NOMBRE'])->assertOk();

        $this->assertSame('zt_rol_uno.accion', $this->permission->fresh()->name);
    }

    public function test_the_role_of_a_permission_changes_only_when_it_is_sent(): void
    {
        $this->actingAsUpdater('Permission');

        $this->edit('Permission', $this->permission, ['role_id' => $this->other_role->id])->assertOk();
        $this->assertSame([$this->other_role->id], $this->permission->roles()->pluck('roles.id')->all());

        $this->edit('Permission', $this->permission, ['title' => 'ZTEST OTRO TITULO'])->assertOk();
        $this->assertSame([$this->other_role->id], $this->permission->roles()->pluck('roles.id')->all());

        $this->edit('Permission', $this->permission, ['role_id' => $this->other_role->id])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
        $this->edit('Permission', $this->permission, ['role_id' => 999999999])->assertStatus(422)->assertJsonValidationErrors(['role_id']);
        $this->edit('Permission', $this->permission, [])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
    }

    public function test_saving_a_permission_empties_only_the_permission_cache(): void
    {
        $this->actingAsUpdater('Permission');
        app(PermissionRegistrar::class)->getPermissions();
        Cache::put('ztest_otra_cache', 'intacta');

        $this->edit('Permission', $this->permission, ['title' => 'ZTEST TITULO CACHE'])->assertOk();

        $this->assertFalse(Cache::has($this->permissionCache()));
        $this->assertSame('intacta', Cache::get('ztest_otra_cache'));
    }

    public function test_permission_full_body_as_the_screen_sends_it(): void
    {
        $this->actingAsUpdater('Permission');

        $this->edit('Permission', $this->permission, ['role_id' => $this->other_role->id, 'name' => 'zt_rol_uno.accion', 'title' => 'ZTEST PERMISO COMPLETO', 'description' => 'ZTEST PERMISO DESCRIPCION UNO'])->assertOk();

        $audit = $this->permission->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertSame(['title'], array_keys($audit->new_values));
    }

    private function submodule(string $name, string $url, ?Permission $permission = null): Submodule
    {
        return $this->make('Submodule', [
            'module_id' => Module::first()->id,
            'permission_id' => ($permission ?? $this->make('Permission', ['name' => 'zt_sub.'.$url, 'title' => 'ZTEST PERMISO '.$name, 'description' => 'ZTEST DESCRIPCION '.$name]))->id,
            'name' => $name,
            'url' => '/'.$url,
            'icon' => 'FaCog',
        ]);
    }

    public function test_each_submodule_field_changes_alone_and_uniques_are_checked_only_when_sent(): void
    {
        $submodule = $this->submodule('Zuno', 'zt_uno');
        $other = $this->submodule('Zdos', 'zt_dos');
        $modules = Module::where('has_submodules', true)->orderBy('id')->pluck('id');
        $new_permission = $this->make('Permission', ['name' => 'zt_sub.nuevo', 'title' => 'ZTEST PERMISO NUEVO SUB', 'description' => 'ZTEST DESCRIPCION NUEVA SUB']);
        $this->actingAsUpdater('Submodule');

        foreach ([['name', 'Znuevo'], ['url', '/zt_nueva'], ['icon', 'FaUsers'], ['module_id', $modules->last()], ['permission_id', $new_permission->id]] as [$field, $value]) {
            $before = $this->attributes($submodule);

            $this->edit('Submodule', $submodule, [$field => $value])->assertOk();

            $this->assertSame([$field], $this->changedKeys($before, $submodule), "Submódulo: al enviar solo {$field}");
        }

        $this->edit('Submodule', $submodule, ['name' => 'Zdos'])->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->edit('Submodule', $submodule, ['url' => '/zt_dos'])->assertStatus(422)->assertJsonValidationErrors(['url']);
        $this->edit('Submodule', $submodule, ['permission_id' => $other->permission_id])->assertStatus(422)->assertJsonValidationErrors(['permission_id']);
        $this->edit('Submodule', $submodule, ['icon' => ''])->assertStatus(422)->assertJsonValidationErrors(['icon']);
    }

    public function test_submodule_empty_unchanged_and_full_bodies(): void
    {
        $submodule = $this->submodule('Zuno', 'zt_uno');
        $this->actingAsUpdater('Submodule');

        $this->edit('Submodule', $submodule, [])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->edit('Submodule', $submodule, ['name' => 'Zuno', 'url' => '/zt_uno'])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');

        $this->edit('Submodule', $submodule, ['module_id' => $submodule->module_id, 'permission_id' => $submodule->permission_id, 'name' => 'Zuno', 'url' => '/zt_uno', 'icon' => 'FaUsers'])->assertOk();
        $audit = $submodule->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertSame(['icon'], array_keys($audit->new_values));
    }
}
