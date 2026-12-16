<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Agrega el permiso del chat de Blessi a una base que ya tiene los permisos cargados (RolesAndPermissionsSeeder no se puede
 * repetir). Se puede ejecutar más de una vez: si el permiso ya existe, no hace nada.
 */
class AssistantChatPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $role = Role::where('name', 'assistant')->first();

        $permission = Permission::firstOrCreate(
            ['name' => 'assistant.chat'],
            [
                'title' => 'Usar el chat de Blessi',
                'description' => 'Permite ver a Blessi, la asistente del chat de Kanri, y conversar con ella. Blessi solo consulta, con los permisos de quien le escribe.',
            ]
        );

        $role?->givePermissionTo($permission);
    }
}
