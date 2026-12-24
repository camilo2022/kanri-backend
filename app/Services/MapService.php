<?php

namespace App\Services;

/**
 * Arma los puntos y líneas del mapa (formato GeoJSON, el de los mapas de la web y el móvil). Las coordenadas van como [longitud, latitud].
 */
class MapService
{
    public function collection(array $features): array
    {
        return ['type' => 'FeatureCollection', 'features' => array_values($features)];
    }

    public function point(float $latitude, float $longitude, array $properties = []): array
    {
        return [
            'type' => 'Feature',
            'geometry' => ['type' => 'Point', 'coordinates' => [$longitude, $latitude]],
            'properties' => $properties,
        ];
    }

    /**
     * @param  array<int, array{0: float, 1: float}>  $points  Pares [latitud, longitud] en orden.
     */
    public function line(array $points, array $properties = []): array
    {
        return [
            'type' => 'Feature',
            'geometry' => ['type' => 'LineString', 'coordinates' => array_map(fn (array $point) => [$point[1], $point[0]], $points)],
            'properties' => $properties,
        ];
    }
}
