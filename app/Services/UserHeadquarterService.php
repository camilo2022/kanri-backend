<?php

namespace App\Services;

use App\Models\User;

/**
 * Sedes a las que un usuario tiene acceso, de a una. Con varias sedes, el usuario indica en cada petición con cuál
 * trabaja (cabecera X-Kanri-Headquarter); con una sola se usa esa.
 */
class UserHeadquarterService
{
    /**
     * Da acceso a una sede; si el usuario ya la tenía no hace nada.
     */
    public function assign(User $user, int $headquarter_id): void
    {
        if (! $user->headquarters()->whereKey($headquarter_id)->exists()) {
            $user->auditAttach('headquarters', [$headquarter_id]);
        }
    }

    /**
     * Quita el acceso a una sede.
     */
    public function remove(User $user, int $headquarter_id): void
    {
        $user->auditDetach('headquarters', [$headquarter_id]);
    }
}
