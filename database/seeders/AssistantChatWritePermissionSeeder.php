<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Agrega el permiso de escribir con Blessi (traslados, turnos y programación desde el chat) a una base que ya tiene los permisos
 * cargados. Se puede ejecutar más de una vez: si el permiso ya existe, solo le actualiza el texto. Lo asigna al rol assistant (si existe); a las personas se les da en Usuarios, a
 * cada una.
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
                'description' => 'Permite hacer cambios con Blessi: traslados, turnos y programación.',
            ]
        );

        $role?->givePermissionTo($permission);
    }
}
