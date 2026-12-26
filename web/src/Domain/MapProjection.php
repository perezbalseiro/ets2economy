<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Proyección Mercator del mapa de fondo public/assets/europe.svg (1400 x 900 más PAD a cada lado).
 * Las constantes salen del script que generó el SVG (d3-geo geoMercator ajustado a lon -25..40, lat 34..71,8).
 * Si se regenera el SVG hay que actualizar SCALE, TX y TY.
 */
final class MapProjection
{
    public const W = 1400;
    public const H = 900;
    /** El fondo se extiende PAD unidades a cada lado (x de -PAD a W + PAD) para llenar pantallas anchas. */
    public const PAD = 1000;
    /** Carreteras de ETS2, en el mismo lienzo que el fondo. La detallada pesa el triple: solo al acercar el mapa. */
    public const ROADS = '/assets/roads.svg?v=1';
    public const ROADS_DETAIL = '/assets/roads-detail.svg?v=1';
    private const SCALE = 750.1024326581894;
    private const TX = 601.8118211717167;
    private const TY = 1373.8082923746638;

    /** @return array{0:float,1:float} [x, y] en coordenadas del SVG */
    public static function point(float $lat, float $lon): array
    {
        [$x, $y] = self::project($lat, $lon);
        return [round($x, 1), round($y, 1)];
    }

    private static function project(float $lat, float $lon): array
    {
        return [self::TX + self::SCALE * deg2rad($lon), self::TY - self::SCALE * log(tan(M_PI / 4 + deg2rad($lat) / 2))];
    }

    /** Inversa de point(). @return array{0:float,1:float} [lat, lon] */
    public static function geo(float $x, float $y): array
    {
        return [rad2deg(2 * atan(exp((self::TY - $y) / self::SCALE)) - M_PI / 2), rad2deg(($x - self::TX) / self::SCALE)];
    }

    /**
     * Posición de ETS2 (x, z de la telemetría) en el mapa. El juego usa una cónica de Lambert (paralelos 37 y 65, origen
     * 50 N 15 E, def/map_data.sii), con Reino Unido e Islandia a otra escala; la malla corrige lo que el mapa del juego se
     * aparta del real, para que un camión en una ciudad salga sobre ella. Los números salen de tools/mapgen/game_grid.py.
     *
     * @return array{0:float,1:float} [x, y] en coordenadas del SVG
     */
    public static function fromGame(float $x, float $z, int $decimals = 1): array
    {
        static $g = null;
        $g ??= require __DIR__ . '/data/game_grid.php';
        if ($x < -31100 && $z < -5500) {
            $m = $g[$x < -45000 && $z < -85000 ? 'iceland' : 'uk'];
            [$x, $z] = [$m[0] * $x + $m[1] * $z + $m[2], $m[3] * $x + $m[4] * $z + $m[5]];
        }
        $half = static fn (float $deg): float => tan(M_PI / 4 + deg2rad($deg) / 2);
        $n = log(cos(deg2rad(37)) / cos(deg2rad(65))) / log($half(65) / $half(37));
        $f = cos(deg2rad(37)) * $half(37) ** $n / $n;
        $a = deg2rad(($x - 16660) * 0.0001729241463);
        $b = $f / $half(50) ** $n + deg2rad(($z - 4150) * 0.000171570875);
        [$px, $py] = self::project(rad2deg(2 * atan(($f / hypot($a, $b)) ** (1 / $n)) - M_PI / 2), 15 + rad2deg(atan2($a, $b) / $n));

        $nx = $g['nx'];
        $u = max(0.0, min($nx - 1.001, ($x - $g['x0']) / $g['step']));
        $v = max(0.0, min(count($g['dx']) / $nx - 1.001, ($z - $g['z0']) / $g['step']));
        $i = (int) $v * $nx + (int) $u;
        $u -= (int) $u;
        $v -= (int) $v;
        $at = static fn (array $d): float => (1 - $v) * ((1 - $u) * $d[$i] + $u * $d[$i + 1]) + $v * ((1 - $u) * $d[$i + $nx] + $u * $d[$i + $nx + 1]);
        return [round($px + $at($g['dx']), $decimals), round($py + $at($g['dy']), $decimals)];
    }
}
