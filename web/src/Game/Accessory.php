<?php
declare(strict_types=1);

namespace Ets2Economy\Game;

/** Unidades de accesorio del guardado, sin id, a partir de la ruta de su definición dentro de def/vehicle. */
final class Accessory
{
    /** @return array{class:string, attributes:array<string, string>} pieza principal: chasis, cabina, motor, caja… */
    public static function main(string $path): array
    {
        return ['class' => 'vehicle_accessory', 'attributes' => self::tail($path)];
    }

    public static function addon(string $path): array
    {
        return ['class' => 'vehicle_addon_accessory', 'attributes' => ['slot_name' => '0', 'slot_hookup' => '0', 'paint_color' => '(1, 1, 1)'] + self::tail($path)];
    }

    /** Placa con el nombre del conductor. */
    public static function plate(string $path): array
    {
        return ['class' => 'vehicle_drv_plate_accessory', 'attributes' => ['text' => '""'] + self::addon($path)['attributes']];
    }

    /**
     * La misma pieza de rueda en cada eje.
     * @param string $code código del catálogo, que empieza por «wheel/»
     * @return list<array>
     */
    public static function wheels(string $code, int $axles): array
    {
        $out = [];
        for ($i = 0; $i < $axles; $i++) {
            $out[] = ['class' => 'vehicle_wheel_accessory', 'attributes' => ['offset' => (string) (2 * $i), 'paint_color' => '(1, 1, 1)'] + self::tail(substr($code, 6))];
        }
        return $out;
    }

    /**
     * @param array<string, string> $own colores de fábrica
     * @param ?string $color RRGGBB elegido para una pintura de color libre. El juego lo quiere en espacio lineal.
     */
    public static function paint(string $path, array $own, ?string $color): array
    {
        if ($color !== null && preg_match('/^[0-9a-f]{6}$/i', $color)) {
            $rgb = array_map(static function (string $h): string {
                $c = hexdec($h) / 255;
                return rtrim(rtrim(sprintf('%.6F', $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4), '0'), '.');
            }, str_split($color, 2));
            $own['base_color'] = '(' . implode(', ', $rgb) . ')';
        }
        $all = ['mask_r_color' => '(1, 0, 0)', 'mask_g_color' => '(0, 1, 0)', 'mask_b_color' => '(0, 0, 1)', 'flake_color' => '(0, 1, 0)',
            'flip_color' => '(1, 0, 0)', 'base_color' => '(1, 1, 1)'];
        return ['class' => 'vehicle_paint_job_accessory', 'attributes' => array_merge($all, array_intersect_key($own, $all)) + self::tail($path)];
    }

    private static function tail(string $path): array
    {
        return ['data_path' => "\"/def/vehicle/{$path}.sii\"", 'refund' => '0'];
    }
}
