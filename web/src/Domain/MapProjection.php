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
    private const SCALE = 750.1024326581894;
    private const TX = 601.8118211717167;
    private const TY = 1373.8082923746638;

    /** @return array{0:float,1:float} [x, y] en coordenadas del SVG */
    public static function point(float $lat, float $lon): array
    {
        $x = self::TX + self::SCALE * deg2rad($lon);
        $y = self::TY - self::SCALE * log(tan(M_PI / 4 + deg2rad($lat) / 2));
        return [round($x, 1), round($y, 1)];
    }
}
