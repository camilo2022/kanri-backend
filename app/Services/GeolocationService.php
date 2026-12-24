<?php

namespace App\Services;

/**
 * Cálculos con coordenadas (grados decimales). Lo usan las visitas, los pedidos y el mapa para saber qué tan lejos
 * estaba alguien de una sucursal.
 */
class GeolocationService
{
    private const EARTH_RADIUS_METERS = 6371000;

    /** Distancia en metros entre dos puntos (fórmula de Haversine). */
    public function distance(float $latitude_a, float $longitude_a, float $latitude_b, float $longitude_b): float
    {
        $delta_latitude = deg2rad($latitude_b - $latitude_a);
        $delta_longitude = deg2rad($longitude_b - $longitude_a);

        $a = sin($delta_latitude / 2) ** 2
            + cos(deg2rad($latitude_a)) * cos(deg2rad($latitude_b)) * sin($delta_longitude / 2) ** 2;

        return self::EARTH_RADIUS_METERS * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** Si el punto está dentro del radio (en metros) alrededor del centro. */
    public function within(float $latitude, float $longitude, float $center_latitude, float $center_longitude, ?int $radius = null): bool
    {
        return $this->distance($latitude, $longitude, $center_latitude, $center_longitude) <= ($radius ?? config('kanri.visit_radius'));
    }
}
