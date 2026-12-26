<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

use Ets2Economy\Web\I18n;
use Ets2Economy\Web\Routes;

/** Camiones en directo: guarda cada muestra del programa y prepara lo que pinta el mapa. */
final class LiveMap
{
    /** El programa envía una muestra cada 5 s; más de esto sin ninguna es que ha dejado de jugar. */
    private const ONLINE_SECONDS = 60;
    /** Tras dejar de jugar, el camión sigue un día en el mapa, apagado, donde se quedó. */
    private const KEEP_HOURS = 24;
    /** Una unidad del mapa son unos 5 km. */
    private const TRAIL_STEP = 1.0;
    private const TRAIL_MAX = 400;
    /** A más distancia de la ruta (unidades del mapa), el conductor va por otro sitio y se traza de nuevo, como mucho cada minuto. */
    private const OFF_ROUTE = 1.5;
    private const REROUTE_SECONDS = 60;

    public function __construct(private readonly \PDO $db)
    {
    }

    /** Guarda la última muestra del jugador y alarga el camino recorrido en el porte. */
    public function record(int $playerId, int $gameTime, array $data): void
    {
        $q = $this->db->prepare('SELECT trail, route FROM player_live WHERE player_id = ?');
        $q->execute([$playerId]);
        [$trail, $route] = array_map(static fn (?string $v) => json_decode((string) $v, true), $q->fetch(\PDO::FETCH_NUM) ?: [null, null]);
        $trip = self::trip($data);
        if ($trip === null) {
            $trail = $route = null;
        } else {
            if (($trail['trip'] ?? null) !== $trip) {
                $trail = ['trip' => $trip, 'points' => []];
            }
            $pos = self::position($data);
            $last = end($trail['points']);
            if ($pos && (!$last || hypot($pos[0] - $last[0], $pos[1] - $last[1]) >= self::TRAIL_STEP)) {
                $trail['points'][] = $pos;
                if (count($trail['points']) > self::TRAIL_MAX) {
                    // Se queda con uno de cada dos: el dibujo apenas cambia
                    $trail['points'] = array_values(array_filter($trail['points'], static fn (int $i) => $i % 2 === 0, ARRAY_FILTER_USE_KEY));
                }
            }
            if ($pos) {
                $route = $this->reroute($route, $trip, $pos, (string) $data['to']);
            }
        }
        $this->db->prepare(
            'INSERT INTO player_live (player_id, game_time_min, payload, trail, route) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE game_time_min = VALUES(game_time_min), payload = VALUES(payload), trail = VALUES(trail), route = VALUES(route), updated_at = NOW()'
        )->execute([$playerId, $gameTime, json_encode((object) $data), $trail ? json_encode($trail) : null,
            $route ? json_encode($route) : null]);
    }

    /**
     * Ruta hasta la ciudad de destino. Se traza al empezar el porte y al salirse de ella; el resto del tiempo vale la guardada.
     *
     * @return array{trip:string, at:int, total:int, km:int, points:list}|null
     */
    private function reroute(?array $route, string $trip, array $pos, string $to): ?array
    {
        $same = $route && $route['trip'] === $trip;
        if ($same && (time() - $route['at'] < self::REROUTE_SECONDS
            || count($route['points']) > 1 && RoadMap::nearest($route['points'], ...$pos)[0] <= self::OFF_ROUTE)) {
            return $route;
        }
        $q = $this->db->prepare('SELECT lat, lon FROM cities WHERE game_code = ? AND lat IS NOT NULL');
        $q->execute([$to]);
        $city = $q->fetch();
        $new = $city ? RoadMap::route($pos, MapProjection::point((float) $city['lat'], (float) $city['lon'])) : null;
        if (!$new) {
            return ['trip' => $trip, 'at' => time(), 'total' => 0, 'km' => 0, 'points' => []];
        }
        // Al trazarla de nuevo, el total del porte cambia en lo mismo que lo que falta
        $total = $same && $route['total'] > 0 ? $route['total'] - self::left($route, $pos)[1] + $new['km'] : $new['km'];
        return ['trip' => $trip, 'at' => time(), 'total' => max($total, $new['km']), 'km' => $new['km'], 'points' => $new['points']];
    }

    /** Lo que queda de la ruta desde donde va el camión. @return array{0:list<array{0:float,1:float}>, 1:int} [puntos, km] */
    private static function left(array $route, array $pos): array
    {
        if (count($route['points']) < 2) {
            return [[], 0];
        }
        [, $at, $behind] = RoadMap::nearest($route['points'], ...$pos);
        return [[$pos, ...array_slice($route['points'], $at + 1)], (int) round($route['km'] * (1 - $behind))];
    }

    /** Jugadores que están enviando muestras ahora mismo. @return list<int> */
    public function onlinePlayers(): array
    {
        return array_map('intval', $this->db->query('SELECT player_id FROM player_live WHERE updated_at > NOW() - INTERVAL ' . self::ONLINE_SECONDS . ' SECOND')
            ->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** Lo que ve cualquiera en el mapa, con los textos ya en el idioma de la página. @return list<array> */
    public function trucks(I18n $i18n): array
    {
        $rows = $this->db->query(
            'SELECT l.player_id, l.payload, l.trail, l.route, TIMESTAMPDIFF(SECOND, l.updated_at, NOW()) AS age, u.display_name
             FROM player_live l JOIN players p ON p.id = l.player_id JOIN users u ON u.id = p.user_id
             WHERE u.deleted_at IS NULL AND l.updated_at > NOW() - INTERVAL ' . self::KEEP_HOURS . ' HOUR
             ORDER BY l.updated_at DESC LIMIT 200'
        )->fetchAll();
        $cities = $rows ? $this->cities() : [];
        $trucks = [];
        foreach ($rows as $r) {
            $d = (array) json_decode($r['payload'], true);
            $pos = self::position($d);
            if (!$pos) {
                continue;
            }
            $online = (int) $r['age'] < self::ONLINE_SECONDS;
            $moving = $online && ($d['paused'] ?? false) !== true;
            $t = [
                'id' => (int) $r['player_id'], 'driver' => $r['display_name'], 'x' => $pos[0], 'y' => $pos[1], 'online' => $online,
                'status' => $online ? $i18n->t($moving ? 'live.driving' : 'live.paused') : $i18n->t('live.offline', ['time' => $i18n->duration(max(1, intdiv((int) $r['age'], 60)))]),
                'speed' => $moving && is_numeric($d['speed_kmh'] ?? null) ? $i18n->number(round((float) $d['speed_kmh'])) . ' km/h' : '',
                'truck' => is_string($d['truck'] ?? null) ? mb_substr(trim($d['truck']), 0, 80) : '',
                'distance' => $i18n->t('live.free'), 'trail' => [], 'route' => [],
            ];
            $t['kind'] = $i18n->t('live.kind') . ' · ' . $t['status'];
            $trip = self::trip($d);
            $from = $cities[$d['from'] ?? ''] ?? null;
            $to = $cities[$d['to'] ?? ''] ?? null;
            if ($trip !== null && $from && $to) {
                $route = (array) json_decode((string) $r['route'], true);
                $t = $this->withTrip($t, $i18n, ($route['trip'] ?? null) === $trip ? $route : null, $from, $to, $d);
                $trail = (array) json_decode((string) $r['trail'], true);
                $t['trail'] = ($trail['trip'] ?? null) === $trip ? $trail['points'] : [];
            }
            $trucks[] = $t;
        }
        return $trucks;
    }

    private function withTrip(array $t, I18n $i18n, ?array $route, array $from, array $to, array $d): array
    {
        $name = static fn (array $c): string => $i18n->lang === 'en' && $c['name_en'] ? $c['name_en'] : $c['name'];
        [$t['route'], $left] = $route ? self::left($route, [$t['x'], $t['y']]) : [[], 0];
        $total = $route['total'] ?? 0;
        // El programa avisa al empezar el porte con la carga y su peso; la muestra solo trae el código de la carga
        $q = $this->db->prepare("SELECT payload FROM telemetry_events WHERE player_id = ? AND event_type = 'job_started' ORDER BY id DESC LIMIT 1");
        $q->execute([$t['id']]);
        $job = (array) json_decode((string) $q->fetchColumn(), true);
        if (($job['cargo.id'] ?? null) !== $d['cargo']) {
            $job = [];
        }
        $cargo = $job['cargo'] ?? '';
        return [
            'from' => $name($from), 'from_code' => $from['iso2'], 'from_url' => Routes::path('city', $i18n->lang, ['slug' => $from['slug']]),
            'to' => $name($to), 'to_code' => $to['iso2'], 'to_url' => Routes::path('city', $i18n->lang, ['slug' => $to['slug']]),
            'cargo' => mb_substr(is_string($cargo) && $cargo !== '' ? $cargo : ucfirst(str_replace('_', ' ', $d['cargo'])), 0, 80),
            'mass' => is_numeric($job['cargo.mass'] ?? null) ? $i18n->number($job['cargo.mass'] / 1000, 1) . ' t' : '',
            'distance' => $total > 0 ? $i18n->t('live.left', ['km' => $i18n->number($left)]) : '',
            'progress' => $total > 0 ? (int) round(100 * max(0, min(1, 1 - $left / $total))) : 0,
        ] + $t;
    }

    /** Todas las ciudades del mapa por su código del juego. */
    private function cities(): array
    {
        $cities = [];
        foreach ($this->db->query(
            'SELECT c.game_code, c.slug, c.name, c.name_en, k.iso2 FROM cities c JOIN countries k ON k.code = c.country_code WHERE c.lat IS NOT NULL'
        )->fetchAll() as $c) {
            $cities[$c['game_code']] = $c;
        }
        return $cities;
    }

    /** Identifica el porte de una muestra; null si va sin carga. */
    private static function trip(array $d): ?string
    {
        foreach (['from', 'to', 'cargo'] as $k) {
            if (!is_string($d[$k] ?? null) || $d[$k] === '') {
                return null;
            }
        }
        return "{$d['from']}|{$d['to']}|{$d['cargo']}";
    }

    /** Posición en el mapa; null si la muestra no la trae (mientras carga la partida llega a cero). */
    public static function position(array $d): ?array
    {
        $x = $d['x'] ?? null;
        $z = $d['z'] ?? null;
        if (!(is_int($x) || is_float($x)) || !(is_int($z) || is_float($z)) || ($x == 0 && $z == 0) || abs($x) > 200000 || abs($z) > 200000) {
            return null;
        }
        return MapProjection::fromGame((float) $x, (float) $z);
    }
}
