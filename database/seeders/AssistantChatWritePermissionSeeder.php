<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Agrega el permiso de escribir con Blessi (aprobar o rechazar traslados desde el chat) a una base que ya tiene los permisos
 * cargados. Se puede ejecutar más de una vez: si el permiso ya existe, no hace nada. El permiso no se le da a nadie: se asigna a
 * cada persona en Usuarios.
 */
class AssistantChatWritePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $role = Role::where('name', 'assistant')->first();

        $permission = Permission::firstOrCreate(
            ['name' => 'assistant.chat.write'],
            [
                'title' => 'Ejecutar acciones con Blessi',
                'description' => 'Permite que Blessi proponga aprobar o rechazar un traslado y que la persona lo confirme en la tarjeta del chat. La acción se hace con los mismos permisos que en la pantalla.',
            ]
        );

        $role?->givePermissionTo($permission);
    }
}
