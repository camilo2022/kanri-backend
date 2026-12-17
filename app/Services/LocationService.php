<?php

namespace App\Services;

use App\Models\City;
use App\Models\Country;
use App\Models\Department;

/**
 * Reglas de ubicación que comparten varias entidades (empresas, sedes): niveles disponibles (país, departamento o
 * ciudad), que sea el último nivel y a qué país pertenece.
 */
class LocationService
{
    /**
     * Niveles de ubicación que puede tener una entidad: la clave viaja en la petición y la clase se guarda en
     * `location_type`.
     */
    public const LOCATION_TYPES = [
        'country' => Country::class,
        'department' => Department::class,
        'city' => City::class,
    ];

    /**
     * La ubicación debe ser el último nivel disponible: si el país tiene departamentos hay que elegir uno, y si el
     * departamento tiene ciudades hay que elegir una. Devuelve el mensaje de error o null.
     */
    public function locationError(string $type, int $id): ?string
    {
        $class = self::LOCATION_TYPES[$type] ?? null;
        $location = $class ? $class::find($id) : null;

        if (! $location) {
            return 'La ubicación no existe.';
        }

        if ($location instanceof Country && $location->departments()->exists()) {
            return 'Debe elegir el departamento.';
        }

        if ($location instanceof Department && $location->cities()->exists()) {
            return 'Debe elegir la ciudad.';
        }

        return null;
    }

    /**
     * País al que pertenece una ubicación (país, departamento o ciudad): acepta la clave de la petición o la clase
     * guardada. Devuelve null si la ubicación no existe.
     */
    public function countryId(string $type, int $id): ?int
    {
        $class = self::LOCATION_TYPES[$type] ?? (in_array($type, self::LOCATION_TYPES, true) ? $type : null);
        $location = $class ? $class::find($id) : null;

        return match (true) {
            $location instanceof Country => $location->id,
            $location instanceof Department => $location->country_id,
            $location instanceof City => $location->department?->country_id,
            default => null,
        };
    }
}
