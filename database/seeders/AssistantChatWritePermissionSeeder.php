<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Agrega el permiso de escribir con Blessi (traslados, turnos y programación desde el chat) a una base que ya tiene los permisos
 * cargados. Se puede ejecutar más de una vez: si el permiso ya existe, solo le actualiza el texto. El permiso no se le da a nadie: se asigna a
 * cada persona en Usuarios.
 */
class AssistantChatWritePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $role = Role::where('name', 'assistant')->first();

        $permission = Permission::updateOrCreate(
            ['name' => 'assistant.chat.write'],
            [
                'title' => 'Ejecutar acciones con Blessi',
                'description' => 'Hacer cambios con Blessi: traslados, turnos y programación',
            ]
        );

        $role?->givePermissionTo($permission);
    }
}
