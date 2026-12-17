<?php

namespace App\Services;

use App\Models\Headquarter;

/**
 * Sede con la que se está trabajando en la petición actual. La fija el middleware ResolveHeadquarter a partir de la
 * cabecera X-Kanri-Headquarter y la leen los modelos que pertenecen a una sede (trait BelongsToHeadquarter).
 */
class ActiveHeadquarter
{
    private ?Headquarter $headquarter = null;

    private bool $all = false;

    public function set(?Headquarter $headquarter, bool $all = false): void
    {
        $this->headquarter = $headquarter;
        $this->all = $all;
    }

    public function get(): ?Headquarter
    {
        return $this->headquarter;
    }

    public function id(): ?int
    {
        return $this->headquarter?->id;
    }

    /**
     * Trabaja con todas las sedes a la vez (solo con el permiso headquarters.all_access).
     */
    public function all(): bool
    {
        return $this->all;
    }

    /**
     * Hay una sede (o todas) resuelta en esta petición; si no, los modelos de sede no se filtran.
     */
    public function resolved(): bool
    {
        return $this->headquarter !== null || $this->all;
    }
}
