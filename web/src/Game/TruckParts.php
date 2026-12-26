<?php
declare(strict_types=1);

namespace Ets2Economy\Game;

/**
 * Traduce las piezas de un camión de la web a los accesorios del guardado, y añade los que el catálogo no tiene porque en el
 * juego no cuestan nada (insignias, cables, soportes) o porque el modelo no los traía.
 *
 * Los códigos son los de vehicle_parts.code: «engine/d16g750», «accessory/mirror/shape1», «wheel/f_tire/1».
 */
final class TruckParts
{
    private const MAIN = ['chassis', 'cabin', 'engine', 'transmission', 'interior', 'head_light'];

    private readonly array $data;

    public function __construct(private readonly string $model)
    {
        if (!self::known($model)) {
            throw new \RuntimeException("El juego no tiene el camión {$model}");
        }
        $this->data = require __DIR__ . "/data/trucks/{$model}.php";
    }

    /** ¿Tiene el juego este camión? Los autobuses, por ejemplo, no están. */
    public static function known(string $model): bool
    {
        return preg_match('/^[a-z0-9_]+\.[a-z0-9_]+$/', $model) === 1 && is_file(__DIR__ . "/data/trucks/{$model}.php");
    }

    /**
     * Todas las piezas que hay que escribir.
     *
     * @param array<string, string> $installed código => nombre corto de la unidad en el juego (vehicle_parts.unit)
     * @return list<string>
     */
    public function complete(array $installed): array
    {
        $bySlot = $names = [];
        foreach ($installed as $code => $unit) {
            $slot = dirname((string) $code);
            if (!str_starts_with($slot, 'paint_job/')) { // pinturas de accesorios sueltos: van con su accesorio
                $bySlot[$slot] = (string) $code;
                $names[] = basename($slot) . ':' . $unit;
            }
        }
        // Un camión con accesorios ya eligió los suyos: solo se añade lo que el catálogo no puede tener y lo obligatorio
        $bare = !array_filter(array_keys($bySlot), static fn (string $s): bool => str_starts_with($s, 'accessory/'));
        $add = function (string $code, bool $force = false) use (&$bySlot, &$names, $bare): bool {
            $slot = dirname($code);
            if (isset($bySlot[$slot]) || !$this->fits($code, $names)
                || !($force || $bare || in_array($slot, $this->data['require'], true) || in_array($code, $this->data['free'], true))) {
                return false;
            }
            $bySlot[$slot] = $code;
            if (isset($this->data['names'][$code])) {
                $names[] = $this->data['names'][$code];
            }
            return true;
        };
        // Las piezas añadidas pueden traer otras, así que se recorre como una cola
        $queue = array_values($bySlot);
        usort($queue, static fn (string $a, string $b): int => self::order($a) <=> self::order($b));
        for ($i = 0; $i < count($queue); $i++) {
            foreach ($this->data['overrides'][$queue[$i]] ?? [] as $code) {
                if ($add($code, true)) {
                    $queue[] = $code;
                }
            }
            foreach ($this->data['defaults'][$queue[$i]] ?? [] as $code) {
                if ($add($code)) {
                    $queue[] = $code;
                }
            }
        }
        foreach ($this->data['defaults'][''] as $code) {
            $add($code);
        }
        foreach ($this->data['fallback'] as $code) {
            // La llanta puede ser de una pieza (rim o wheel) en vez de disco
            if (preg_match('~^wheel/([fr])_disc/~', $code, $m) && (isset($bySlot["wheel/{$m[1]}_rim"]) || isset($bySlot["wheel/{$m[1]}_wheel"]))) {
                continue;
            }
            $add($code, true);
        }
        // El orden no cambia nada en el juego, pero así el guardado sale siempre igual
        ksort($bySlot);
        return array_values(array_map($this->paint(...), $bySlot, array_fill(0, count($bySlot), $names)));
    }

    /** @return array{0:int, 1:int} ejes delanteros y traseros */
    public function axles(array $codes): array
    {
        foreach ($codes as $code) {
            if (isset($this->data['axles'][$code])) {
                return $this->data['axles'][$code];
            }
        }
        return [1, 1];
    }

    /**
     * Unidades de accesorio del guardado, en orden y sin id.
     *
     * @param list<string> $codes
     * @param ?string $color RRGGBB de las pinturas de color a elegir
     * @return list<array{class:string, attributes:array<string, string>}>
     */
    public function units(array $codes, ?string $color): array
    {
        $out = [['class' => 'vehicle_accessory', 'attributes' => $this->tail('data')]];
        [$front, $rear] = $this->axles($codes);
        foreach ($codes as $code) {
            $slot = dirname($code);
            if (str_starts_with($slot, 'wheel/')) {
                $axles = str_starts_with($slot, 'wheel/f_') ? $front : $rear;
                for ($i = 0; $i < $axles; $i++) {
                    $out[] = ['class' => 'vehicle_wheel_accessory', 'attributes' => ['offset' => (string) (2 * $i), 'paint_color' => '(1, 1, 1)'] + $this->tail($code)];
                }
            } elseif ($slot === 'paint_job') {
                $out[] = ['class' => 'vehicle_paint_job_accessory', 'attributes' => $this->colors($code, $color) + $this->tail($code)];
            } elseif (in_array($slot, self::MAIN, true)) {
                $out[] = ['class' => 'vehicle_accessory', 'attributes' => $this->tail($code)];
            } else {
                $plate = in_array($slot, ['accessory/drv_plate', 'accessory/codrv_plate'], true);
                $out[] = ['class' => $plate ? 'vehicle_drv_plate_accessory' : 'vehicle_addon_accessory', 'attributes' => ($plate ? ['text' => '""'] : [])
                    + ['slot_name' => '0', 'slot_hookup' => '0', 'paint_color' => '(1, 1, 1)'] + $this->tail($code)];
            }
        }
        return $out;
    }

    private function tail(string $code): array
    {
        $path = str_starts_with($code, 'wheel/') ? substr($code, 6) : "truck/{$this->model}/{$code}";
        return ['data_path' => "\"/def/vehicle/{$path}.sii\"", 'refund' => '0'];
    }

    /** Colores de fábrica de la pintura o, si es de color libre, el elegido. El juego los quiere en espacio lineal. */
    private function colors(string $code, ?string $color): array
    {
        $own = $this->data['color'][$code] ?? $this->data['color'][(string) preg_replace('/_[abc]$/', '', $code)] ?? [];
        if ($color !== null && preg_match('/^[0-9a-f]{6}$/i', $color)) {
            $rgb = array_map(static function (string $h): string {
                $c = hexdec($h) / 255;
                return rtrim(rtrim(sprintf('%.6F', $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4), '0'), '.');
            }, str_split($color, 2));
            $own['base_color'] = '(' . implode(', ', $rgb) . ')';
        }
        $all = ['mask_r_color' => '(1, 0, 0)', 'mask_g_color' => '(0, 1, 0)', 'mask_b_color' => '(0, 0, 1)', 'flake_color' => '(0, 1, 0)',
            'flip_color' => '(1, 0, 0)', 'base_color' => '(1, 1, 1)'];
        return array_merge($all, array_intersect_key($own, $all));
    }

    /** El catálogo tiene una sola entrada por pintura; en el juego puede haber una por tamaño de cabina. */
    private function paint(string $code, array $names): string
    {
        foreach ($this->data['paint'][$code] ?? [] as $variant => $cabins) {
            if (!$cabins || array_intersect($cabins, $names)) {
                return $variant;
            }
        }
        return isset($this->data['paint'][$code]) ? (string) array_key_first($this->data['paint'][$code]) : $code;
    }

    /** suitable_for puede nombrar piezas de varios tipos: hace falta una montada de cada tipo que nombre y que el camión tenga. */
    private function fits(string $code, array $names): bool
    {
        $want = [];
        foreach ($this->data['suitable'][$code] ?? [] as $s) {
            $want[strstr($s, ':', true)][] = $s;
        }
        foreach ($want as $options) {
            if (!array_intersect($options, $names)) {
                return false;
            }
        }
        return true;
    }

    private static function order(string $code): int
    {
        $i = array_search(dirname($code), self::MAIN, true);
        return $i === false ? 9 : $i;
    }
}
