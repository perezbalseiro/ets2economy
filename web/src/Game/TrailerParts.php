<?php
declare(strict_types=1);

namespace Ets2Economy\Game;

/**
 * Convierte un remolque de la web en los del guardado. Un tren de carretera son varios enganchados, pero la web guarda una sola pieza
 * por hueco: se parte de la configuración de concesionario que más se le parece y se le aplica lo que el jugador haya cambiado.
 *
 * Los códigos son los de vehicle_parts.code: «chassis/ch_3», «accessory/r_bumper/euro_3», «wheel/trailer_wheel/r_tire/385_55_r22_t».
 */
final class TrailerParts
{
    private const MAIN = ['chassis', 'body'];

    private readonly array $data;

    public function __construct(private readonly string $model)
    {
        if (!self::known($model)) {
            throw new \RuntimeException("El juego no tiene el remolque {$model}");
        }
        $this->data = require __DIR__ . "/data/trailers/{$model}.php";
    }

    public static function known(string $model): bool
    {
        return preg_match('/^[a-z0-9_]+\.[a-z0-9_]+$/', $model) === 1 && is_file(__DIR__ . "/data/trailers/{$model}.php");
    }

    /**
     * Piezas de cada remolque enganchado, del primero al último.
     *
     * @param array<string, array{unit:string, suitable:list<string>, usable:bool}> $installed por código; usable = el jugador tiene su DLC
     * @return list<array<string, string>> hueco => código
     */
    public function chain(array $installed): array
    {
        $slots = [];
        foreach ($installed as $code => $part) {
            $slots[dirname((string) $code)] = (string) $code;
        }
        $main = array_filter(array_intersect_key($slots, array_flip(self::MAIN)), static fn (string $code): bool => $installed[$code]['usable']);
        $chain = $this->frame(array_keys($installed), $main);
        $stock = array_merge(...array_map('array_values', $chain));
        foreach ($chain as &$parts) {
            foreach ($parts as $slot => $code) {
                // Lo que se vende y ya no está montado, lo quitó el jugador. Lo que no se vende va siempre que encaje
                $sold = !in_array($code, $this->data['free'], true);
                if (!in_array($slot, self::MAIN, true) && ($sold ? !isset($slots[$slot]) : !$this->fits($this->data['suitable'][$code] ?? [], $parts, $installed))) {
                    unset($parts[$slot]);
                }
            }
            foreach ($slots as $slot => $code) {
                $p = $installed[$code];
                if (!in_array($slot, self::MAIN, true) && !str_starts_with($slot, 'paint_job/') && $p['usable'] && !in_array($code, $stock, true)
                    && (count($chain) === 1 || $this->fits($p['suitable'], $parts, $installed))) {
                    $parts[$slot] = $code;
                }
            }
            foreach (['', $parts['chassis'], $parts['body'] ?? ''] as $from) {
                foreach ($this->data['defaults'][$from] ?? [] as $code) {
                    $parts[dirname($code)] ??= $code;
                }
            }
            if (isset($parts['paint_job'])) {
                $parts['paint_job'] = $this->paint($parts['paint_job'], $parts, $installed);
            }
            ksort($parts); // el orden no cambia nada en el juego, pero así el guardado sale siempre igual
        }
        return $chain;
    }

    /** ¿Lleva el juego el chasis y la caja montados? Si no se admiten juntos, chain() deja uno de los de serie. @param list<string> $codes todo lo montado */
    public function admits(array $codes): bool
    {
        $main = array_intersect_key(array_combine(array_map('dirname', $codes), $codes), array_flip(self::MAIN));
        return !array_diff($main, ...array_map('array_values', $this->frame($codes, $main)));
    }

    /** Ejes de cada remolque. @param list<array<string, string>> $chain */
    public function axles(array $chain): array
    {
        return array_map(fn (array $parts): int => $this->data['axles'][$parts['chassis']], $chain);
    }

    /**
     * Definición del conjunto (trailer_def): pesos, volumen y tipo de caja, que deciden qué cargas admite.
     * @return array<string, string|list<string>>
     */
    public function definition(array $chain): array
    {
        $name = $this->data['sets'][$this->key($chain)] ?? throw new \RuntimeException("El juego no admite esta combinación de {$this->model}");
        $list = static fn (array $v): string|array => $v ?: '0';
        $d = $this->data['defs'][$name];
        return ['trailer' => '""', 'source_name' => "\"{$name}\"", 'country_validity' => $list($d['country_validity']), 'mass_ratio' => $list($d['mass_ratio'])] + $d;
    }

    /**
     * Unidades de accesorio de un remolque, sin id.
     * @param array<string, string> $parts
     * @return list<array{class:string, attributes:array<string, string>}>
     */
    public function units(array $parts, ?string $color): array
    {
        $out = [Accessory::main("trailer_owned/{$this->model}/data")];
        foreach ($parts as $slot => $code) {
            $path = "trailer_owned/{$this->model}/{$code}";
            match (true) {
                str_starts_with($slot, 'wheel/') => array_push($out, ...Accessory::wheels($code, $this->data['axles'][$parts['chassis']])),
                $slot === 'paint_job' => $out[] = Accessory::paint($path, $this->data['color'][$code] ?? [], $color),
                in_array($slot, self::MAIN, true) => $out[] = Accessory::main($path),
                default => $out[] = Accessory::addon($path),
            };
        }
        return $out;
    }

    /** Configuración con más piezas en común; a igualdad, la de menos piezas que el remolque no tiene. @return list<list<string>> */
    private function config(array $codes): array
    {
        $best = [];
        $score = -INF;
        foreach ($this->data['configs'] as $chain) {
            $all = array_unique(array_merge(...$chain));
            $missing = count(array_diff($all, $codes, $this->data['free']));
            $n = count($codes) - count(array_diff($codes, $all)) - $missing / 100;
            if ($n > $score) {
                [$best, $score] = [$chain, $n];
            }
        }
        return $best;
    }

    /**
     * Los remolques de serie más parecidos, ya con el chasis y la caja que el juego admita.
     *
     * @param list<string> $codes todo lo montado
     * @param array<string, string> $main chasis y caja
     * @return list<array<string, string>> hueco => código
     */
    private function frame(array $codes, array $main): array
    {
        $chain = [];
        foreach ($this->config($codes) as $parts) {
            $chain[] = array_combine(array_map('dirname', $parts), $parts);
        }
        // Un chasis más largo solo vale con su caja: primero los dos a la vez y, si no, el que se pueda
        foreach (array_filter([$main, ...array_map(static fn (string $slot): array => array_intersect_key($main, [$slot => 1]), self::MAIN)]) as $new) {
            $this->swap($chain, $new);
        }
        return $chain;
    }

    /** Pone otro chasis, otra caja o los dos en el primer remolque donde el juego lo admita. @param array<string, string> $new */
    private function swap(array &$chain, array $new): void
    {
        foreach ($chain as $parts) {
            if (!array_diff_assoc($new, $parts)) {
                return; // ya lo lleva
            }
        }
        foreach ($chain as $i => $parts) {
            $try = $chain;
            $try[$i] = array_merge($parts, array_intersect_key($new, $parts));
            if (!array_diff_key($new, $parts) && isset($this->data['sets'][$this->key($try)])) {
                $chain = $try;
                return;
            }
        }
    }

    private function key(array $chain): string
    {
        return implode('+', array_map('basename', array_column($chain, 'chassis'))) . '|' . implode('+', array_map('basename', array_column($chain, 'body')));
    }

    /** @param list<string> $want unidades con las que encaja («chassis:ch_3» o solo «ch_3»); basta con una */
    private function fits(array $want, array $parts, array $installed): bool
    {
        if (!$want) {
            return true;
        }
        foreach ($parts as $code) {
            $name = $this->data['names'][$code] ?? (isset($installed[$code]) ? basename(dirname($code)) . ':' . $installed[$code]['unit'] : '');
            if ($name !== '' && (in_array($name, $want, true) || in_array(substr($name, strpos($name, ':') + 1), $want, true))) {
                return true;
            }
        }
        return false;
    }

    /** El catálogo tiene una sola entrada por pintura; en el juego puede haber una por caja. */
    private function paint(string $code, array $parts, array $installed): string
    {
        $variants = $this->data['paint'][$code] ?? [];
        foreach ($variants as $variant => $bodies) {
            if ($this->fits($bodies, $parts, $installed)) {
                return $variant;
            }
        }
        return $variants ? (string) array_key_first($variants) : $code;
    }
}
