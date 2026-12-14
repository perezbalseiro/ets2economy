<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/** Distancias entre ciudades. Provisional: gran círculo por un factor de carretera hasta importar el grafo del juego. */
final class Geo
{
    public const ROAD_FACTOR = 1.25;

    public static function roadKm(float $lat1, float $lon1, float $lat2, float $lon2): int
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
        $km = 2 * $r * asin(min(1.0, sqrt($a)));
        return (int) round($km * self::ROAD_FACTOR);
    }

    /** @param array{lat:mixed,lon:mixed} $a @param array{lat:mixed,lon:mixed} $b */
    public static function between(array $a, array $b): int
    {
        return self::roadKm((float) $a['lat'], (float) $a['lon'], (float) $b['lat'], (float) $b['lon']);
    }
}
