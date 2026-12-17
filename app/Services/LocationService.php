<?php

namespace App\Services;

use App\Models\City;
use App\Models\Country;
use App\Models\Department;

class LocationService
{
    /**
     * Niveles de ubicación: la clave viaja en la petición y la clase se guarda en la columna location_type.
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
     * País al que pertenece una ubicación (el mismo país, el del departamento o el de la ciudad), o null si no existe.
     */
    public function countryId(string $type, int $id): ?int
    {
        $class = self::LOCATION_TYPES[$type] ?? null;
        $location = $class ? $class::find($id) : null;

        return match (true) {
            $location instanceof Country => $location->id,
            $location instanceof Department => $location->country_id,
            $location instanceof City => $location->department?->country_id,
            default => null,
        };
    }
}
