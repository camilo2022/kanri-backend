<?php

namespace Tests\Feature;

use App\Models\Module;
use App\Models\Permission;
use App\Models\Submodule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Un módulo es una carpeta (con submódulos) o una página directa (con su propia url y permiso). Se valida al crear,
 * al editar, al crear o restaurar submódulos, y la navegación de /auth/user.
 */
class ModuleNavigationTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private function permission(string $name): Permission
    {
        return $this->make('Permission', ['name' => 'zt_nav.'.$name, 'title' => 'ZTEST '.$name, 'description' => 'ZTEST '.$name]);
    }

    private function folder(string $name = 'Ztest carpeta'): Module
    {
        return $this->make('Module', ['name' => $name, 'icon' => 'FaZtest', 'has_submodules' => true]);
    }

    private function page(string $name, string $url, ?Permission $permission = null): Module
    {
        return $this->make('Module', [
            'name' => $name,
            'icon' => 'FaZtest',
            'has_submodules' => false,
            'url' => '/'.$url,
            'permission_id' => ($permission ?? $this->permission($url))->id,
        ]);
    }

    private function submodule(Module $module, string $url, ?Permission $permission = null): Submodule
    {
        return $this->make('Submodule', [
            'module_id' => $module->id,
            'permission_id' => ($permission ?? $this->permission($url))->id,
            'name' => 'Zsub '.$url,
            'url' => '/'.$url,
            'icon' => 'FaCog',
        ]);
    }

    private function admin(): void
    {
        $this->actingAs($this->makeUser([
            'navegation.modules.store', 'navegation.modules.update',
            'navegation.modules.submodules.store', 'navegation.modules.submodules.update', 'navegation.modules.submodules.restore',
        ]), 'sanctum');
    }

    public function test_a_module_is_a_folder_by_default(): void
    {
        $this->admin();

        $this->postJson('/api/navegation/modules/store', ['name' => 'Ztest uno', 'icon' => 'FaZtest'])
            ->assertCreated()
            ->assertJsonPath('data.module.has_submodules', true)
            ->assertJsonPath('data.module.url', null)
            ->assertJsonPath('data.module.permission_id', null);
    }

    public function test_a_folder_cannot_have_url_or_permission(): void
    {
        $this->admin();
        $permission = $this->permission('carpeta');

        $this->postJson('/api/navegation/modules/store', ['name' => 'Ztest uno', 'icon' => 'FaZtest', 'url' => '/zt_carpeta', 'permission_id' => $permission->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['url', 'permission_id']);
    }

    public function test_format_errors_explain_the_rule(): void
    {
        $this->admin();

        $this->postJson('/api/navegation/modules/store', ['name' => 'Ztest 1', 'icon' => 'ztest', 'has_submodules' => false, 'url' => '/prueba-claude', 'permission_id' => $this->permission('formato')->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'name' => 'Usa solo letras y espacios; no se permiten números ni símbolos.',
                'url' => 'Usa letras minúsculas, guion bajo y barras, sin guion medio ni números, por ejemplo /tipos_bota.',
                'icon' => 'Debe ser el nombre de un ícono, por ejemplo FaHome.',
            ]);
    }

    public function test_a_direct_page_needs_url_and_permission(): void
    {
        $this->admin();

        $this->postJson('/api/navegation/modules/store', ['name' => 'Ztest uno', 'icon' => 'FaZtest', 'has_submodules' => false])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['url', 'permission_id']);

        $permission = $this->permission('pagina');

        $this->postJson('/api/navegation/modules/store', ['name' => 'Ztest uno', 'icon' => 'FaZtest', 'has_submodules' => false, 'url' => '/zt_pagina', 'permission_id' => $permission->id])
            ->assertCreated()
            ->assertJsonPath('data.module.has_submodules', false)
            ->assertJsonPath('data.module.url', '/zt_pagina')
            ->assertJsonPath('data.module.permission_id', $permission->id);
    }

    public function test_url_and_permission_cannot_repeat_between_modules_and_submodules(): void
    {
        $this->admin();
        $sub = $this->submodule($this->folder(), 'zt_sub');
        $page = $this->page('Ztest pagina', 'zt_pag');

        foreach ([$sub, $page] as $other) {
            $this->postJson('/api/navegation/modules/store', ['name' => 'Ztest nueva', 'icon' => 'FaZtest', 'has_submodules' => false, 'url' => $other->url, 'permission_id' => $other->permission_id])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['url', 'permission_id']);
        }

        $folder = $this->folder('Ztest otra');

        $this->postJson('/api/navegation/modules/submodules/store', ['module_id' => $folder->id, 'permission_id' => $page->permission_id, 'name' => 'Zsub nueva', 'url' => $page->url, 'icon' => 'FaCog'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['url', 'permission_id']);
    }

    public function test_has_submodules_changes_only_without_submodules_even_deleted_ones(): void
    {
        $this->admin();
        $folder = $this->folder();
        $permission = $this->permission('cambio');

        $submodule = $this->submodule($folder, 'zt_hijo');

        $this->putJson("/api/navegation/modules/update/{$folder->id}", ['has_submodules' => false, 'url' => '/zt_cambio', 'permission_id' => $permission->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['has_submodules'])
            ->assertJsonCount(1, 'errors.has_submodules');

        $submodule->delete();

        $this->putJson("/api/navegation/modules/update/{$folder->id}", ['has_submodules' => false, 'url' => '/zt_cambio', 'permission_id' => $permission->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['has_submodules']);

        $submodule->forceDelete();

        $this->putJson("/api/navegation/modules/update/{$folder->id}", ['has_submodules' => false, 'url' => '/zt_cambio', 'permission_id' => $permission->id])
            ->assertOk()
            ->assertJsonPath('data.module.has_submodules', false);

        $this->putJson("/api/navegation/modules/update/{$folder->id}", ['has_submodules' => true])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['url', 'permission_id']);

        $this->putJson("/api/navegation/modules/update/{$folder->id}", ['has_submodules' => true, 'url' => null, 'permission_id' => null])
            ->assertOk()
            ->assertJsonPath('data.module.has_submodules', true)
            ->assertJsonPath('data.module.url', null);
    }

    public function test_editing_a_direct_page_validates_effective_values(): void
    {
        $this->admin();
        $page = $this->page('Ztest pagina', 'zt_pag');

        $this->putJson("/api/navegation/modules/update/{$page->id}", ['url' => null])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['url']);

        $this->putJson("/api/navegation/modules/update/{$page->id}", ['url' => '/zt_pag_nueva'])
            ->assertOk()
            ->assertJsonPath('data.module.url', '/zt_pag_nueva');

        $this->putJson("/api/navegation/modules/update/{$page->id}", ['url' => '/zt_pag_nueva'])
            ->assertStatus(422)
            ->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
    }

    public function test_a_direct_page_cannot_receive_submodules_nor_restore_them(): void
    {
        $this->admin();
        $page = $this->page('Ztest pagina', 'zt_pag');
        $folder = $this->folder();
        $submodule = $this->submodule($folder, 'zt_hijo');
        $permission = $this->permission('nuevo');

        $this->postJson('/api/navegation/modules/submodules/store', ['module_id' => $page->id, 'permission_id' => $permission->id, 'name' => 'Zsub nueva', 'url' => '/zt_nueva', 'icon' => 'FaCog'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['module_id']);

        $this->putJson("/api/navegation/modules/submodules/update/{$submodule->id}", ['module_id' => $page->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['module_id']);

        $submodule->delete();
        Module::whereKey($folder->id)->update(['has_submodules' => false, 'url' => '/zt_forzada', 'permission_id' => $this->permission('forzada')->id]);

        $this->patchJson("/api/navegation/modules/submodules/restore/{$submodule->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['id']);
    }

    public function test_navigation_lists_folders_and_direct_pages_in_order_without_empty_submodules(): void
    {
        $folder = $this->folder('Ztest carpeta');
        $allowed = $this->submodule($folder, 'zt_permitido');
        $this->submodule($folder, 'zt_oculto');
        $page = $this->page('Ztest pagina', 'zt_pag');
        $other_page = $this->page('Ztest ajena', 'zt_ajena');
        $other_folder = $this->folder('Ztest vacia');
        $this->submodule($other_folder, 'zt_vacio');

        $user = $this->makeUser([]);
        $user->givePermissionTo([$allowed->permission_id, $page->permission_id]);
        $this->actingAs($user, 'sanctum');

        $response = $this->getJson('/api/auth/user')->assertOk();
        $navegation = collect($response->json('data.navegation'))->whereIn('id', [$folder->id, $page->id, $other_page->id, $other_folder->id]);

        $this->assertSame([$folder->id, $page->id], $navegation->pluck('id')->values()->all());

        $folder_json = $navegation->firstWhere('id', $folder->id);
        $this->assertSame([$allowed->id], collect($folder_json['submodules'])->pluck('id')->all());

        $page_json = $navegation->firstWhere('id', $page->id);
        $this->assertFalse($page_json['has_submodules']);
        $this->assertSame('/zt_pag', $page_json['url']);
        $this->assertArrayNotHasKey('submodules', $page_json);
    }
}
