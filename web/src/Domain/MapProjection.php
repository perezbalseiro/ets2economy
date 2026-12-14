<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Proyección Mercator del mapa de fondo public/assets/europe.svg (1400 x 900).
 * Las constantes salen del script que generó el SVG (d3-geo geoMercator ajustado a lat 34..71,5).
 * Si se regenera el SVG hay que actualizar SCALE, TX y TY.
 */
final class MapProjection
{
    public const W = 1400;
    public const H = 900;
    private const SCALE = 760.6464358035818;
    private const TX = 487.58744402668515;
    private const TY = 1380.468497578115;

    /** @return array{0:float,1:float} [x, y] en coordenadas del SVG */
    public static function point(float $lat, float $lon): array
    {
        $x = self::TX + self::SCALE * deg2rad($lon);
        $y = self::TY - self::SCALE * log(tan(M_PI / 4 + deg2rad($lat) / 2));
        return [round($x, 1), round($y, 1)];
    }
}
