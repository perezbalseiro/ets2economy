<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Rutas por la red de carreteras real de ETS2 (data/roads.php, sacada de los mapas del juego con tools/mapgen/game_roads.py).
 * Coordenadas del mapa de la web. Trazar una ruta carga toda la red y tarda unas décimas: se hace al empezar el porte o al
 * desviarse, no cada vez que alguien mira el mapa.
 */
final class RoadMap
{
    /** Cuánto cuesta un km según la vía (autopista, autovía, local, ferry): el camión prefiere las rápidas. */
    private const COST = [1.0, 1.05, 1.35, 1.6];
    /** Embarcar equivale a estos km: solo compensa si ahorra un buen rodeo. */
    private const BOARDING = 60;

    /**
     * @param array{0:float,1:float} $from @param array{0:float,1:float} $to
     * @return array{points:list<array{0:float,1:float}>, km:int}|null null si no hay camino
     */
    public static function route(array $from, array $to): ?array
    {
        $map = require __DIR__ . '/data/roads.php';
        $xy = $map['nodes'];
        $edges = $map['edges'];
        [$fx, $fy, $tx, $ty] = [$from[0] * 10, $from[1] * 10, $to[0] * 10, $to[1] * 10];

        // Se sale desde el tramo más cercano al camión y se llega al cruce más cercano al destino
        $links = [];
        $first = 0;
        $nearest = INF;
        foreach ($edges as $i => $e) {
            $links[$e[0]][] = $i;
            $links[$e[1]][] = $i;
            if ($e[3] === 3) {
                continue;
            }
            // Descarte rápido: el tramo no puede estar más cerca que su extremo menos su largo (1 km son menos de 3 décimas)
            $gap = max(abs($xy[2 * $e[0]] - $fx), abs($xy[2 * $e[0] + 1] - $fy)) - 3 * $e[2];
            if ($gap < $nearest) {
                $d = self::nearest(self::line($xy, $e), $fx, $fy)[0];
                if ($d < $nearest) {
                    [$nearest, $first] = [$d, $i];
                }
            }
        }
        $goal = 0;
        $nearest = INF;
        for ($i = 0, $n = count($xy); $i < $n; $i += 2) {
            $d = ($xy[$i] - $tx) ** 2 + ($xy[$i + 1] - $ty) ** 2;
            if ($d < $nearest) {
                [$nearest, $goal] = [$d, intdiv($i, 2)];
            }
        }

        // A*: lo que falta en línea recta (como mucho 0,8 km por décima en el sur del mapa) nunca supera el coste real
        $guess = static fn (int $c): float => 0.35 * hypot($xy[2 * $c] - $xy[2 * $goal], $xy[2 * $c + 1] - $xy[2 * $goal + 1]);
        [, $at, $share] = self::nearest(self::line($xy, $edges[$first]), $fx, $fy);
        $cost = $via = $done = [];
        $queue = new \SplPriorityQueue();
        foreach ([[$edges[$first][0], $share], [$edges[$first][1], 1 - $share]] as [$c, $part]) {
            $cost[$c] = $part * $edges[$first][2] * self::COST[$edges[$first][3]];
            $queue->insert($c, -$cost[$c] - $guess($c));
        }
        while (!$queue->isEmpty()) {
            $c = $queue->extract();
            if ($c === $goal) {
                break;
            }
            if (isset($done[$c])) {
                continue;
            }
            $done[$c] = true;
            foreach ($links[$c] as $i) {
                $e = $edges[$i];
                $next = $e[0] === $c ? $e[1] : $e[0];
                $total = $cost[$c] + $e[2] * self::COST[$e[3]] + ($e[3] === 3 ? self::BOARDING : 0);
                if ($total < ($cost[$next] ?? INF)) {
                    $cost[$next] = $total;
                    $via[$next] = [$i, $c];
                    $queue->insert($next, -$total - $guess($next));
                }
            }
        }
        if (!isset($cost[$goal])) {
            return null;
        }

        $legs = [];
        for ($c = $goal; isset($via[$c]); $c = $via[$c][1]) {
            $legs[] = $via[$c];
        }
        // Si la ruta pasa por el tramo de salida, el camión ya está dentro: se empieza por el otro extremo
        $last = end($legs);
        if ($last && $last[0] === $first) {
            array_pop($legs);
            $c = $edges[$first][0] === $c ? $edges[$first][1] : $edges[$first][0];
        }
        $line = self::line($xy, $edges[$first]);
        $points = $c === $edges[$first][1] ? array_slice($line, $at + 1) : array_reverse(array_slice($line, 0, $at + 1));
        $km = $edges[$first][2] * ($c === $edges[$first][1] ? 1 - $share : $share);
        foreach (array_reverse($legs) as [$i, $from]) {
            $line = self::line($xy, $edges[$i]);
            array_push($points, ...array_slice($edges[$i][0] === $from ? $line : array_reverse($line), 1));
            $km += $edges[$i][2];
        }
        return ['points' => array_map(static fn (array $p): array => [$p[0] / 10, $p[1] / 10], $points), 'km' => (int) round($km)];
    }

    /**
     * Punto de la línea más cercano a (x, y).
     *
     * @return array{0:float,1:int,2:float} [distancia, índice del segmento, parte de la línea que queda detrás (0 a 1)]
     */
    public static function nearest(array $line, float $x, float $y): array
    {
        $best = [INF, 0, 0.0];
        $behind = 0.0;
        for ($i = 0, $n = count($line) - 1; $i < $n; $i++) {
            [$ax, $ay] = $line[$i];
            $dx = $line[$i + 1][0] - $ax;
            $dy = $line[$i + 1][1] - $ay;
            $size = $dx * $dx + $dy * $dy;
            $t = $size > 0 ? max(0.0, min(1.0, (($x - $ax) * $dx + ($y - $ay) * $dy) / $size)) : 0.0;
            $d = hypot($ax + $t * $dx - $x, $ay + $t * $dy - $y);
            $length = sqrt($size);
            if ($d < $best[0]) {
                $best = [$d, $i, $behind + $t * $length];
            }
            $behind += $length;
        }
        $best[2] = $behind > 0 ? $best[2] / $behind : 0.0;
        return $best;
    }

    private static function line(array $xy, array $e): array
    {
        $line = [[$xy[2 * $e[0]], $xy[2 * $e[0] + 1]]];
        for ($i = 4, $n = count($e); $i < $n; $i += 2) {
            $line[] = [$e[$i], $e[$i + 1]];
        }
        $line[] = [$xy[2 * $e[1]], $xy[2 * $e[1] + 1]];
        return $line;
    }
}
