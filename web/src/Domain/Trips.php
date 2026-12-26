<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Historial de viajes del conductor: cada trabajo de ETS2, de principio a fin, con su recorrido y todo lo que pasó.
 * Se monta con lo que envía el programa: los eventos abren y cierran el viaje, y de las muestras salen el recorrido, el consumo y
 * lo que ETS2 no avisa (repostajes, daños de la carga y descansos).
 */
final class Trips
{
    public const PAGE = 20;
    /** Lo que cuenta como incidencia en el historial. */
    public const INCIDENTS = ['fine', 'cargo_damage', 'truck_damage', 'trailer_damage', 'tacho_infringement'];
    /** Metros del juego entre dos puntos del recorrido (el mapa de ETS2 está a escala 1:19). */
    private const POINT_STEP = 200;
    /** Dos avisos iguales con menos minutos de juego entre ellos son el mismo repostaje o el mismo golpe. */
    private const SAME_EVENT_MIN = 10;
    /** Un salto del reloj de al menos esto sin moverse del sitio es un descanso. */
    private const REST_MIN = 30;
    /** Piezas de los desgastes que envía el programa, en su orden. */
    private const PARTS = ['truck' => ['engine', 'transmission', 'cabin', 'chassis', 'wheels'], 'trailer' => ['body', 'chassis', 'wheels']];
    /** Lo que sube una pieza de una muestra a otra por un golpe; el desgaste normal es mucho más lento. */
    private const KNOCK = 0.002;

    public function __construct(private readonly \PDO $db)
    {
    }

    /**
     * Apunta en su viaje un evento recién guardado en telemetry_events.
     *
     * @return ?int viaje al que pertenece; null si el conductor iba sin trabajo
     */
    public function record(int $playerId, int $eventId, string $type, int $gameTime, array $data): ?int
    {
        $trip = $this->current($playerId);
        if ($type === 'job_started') {
            $trip = $this->start($playerId, $trip, $gameTime, $data);
        } elseif ($type === 'job_delivered' || $type === 'job_cancelled') {
            $trip = $this->finish($trip ?? $this->open($playerId, $gameTime, $data), $type === 'job_delivered', $gameTime, $data);
        } elseif ($type === 'tacho_summary' || $type === 'tacho_infringement') {
            // El tacógrafo puede avisar con el viaje ya cerrado, e incluso con el siguiente empezado
            $q = $this->db->prepare('SELECT * FROM trips WHERE player_id = ? AND started_game_min < ? ORDER BY id DESC LIMIT 1');
            $q->execute([$playerId, $gameTime]);
            $trip = $q->fetch() ?: null;
            if ($trip && $type === 'tacho_summary') {
                $min = static fn (string $k): ?int => is_int($data[$k] ?? null) && $data[$k] >= 0 && $data[$k] < 1000000 ? $data[$k] : null;
                $this->db->prepare('UPDATE trips SET drive_min = COALESCE(?, drive_min), work_min = ?, rest_min = ? WHERE id = ?')
                    ->execute([$min('drive_min'), $min('work_min'), $min('rest_min'), $trip['id']]);
            }
        }
        if (!$trip) {
            return null;
        }
        $this->db->prepare('UPDATE telemetry_events SET trip_id = ? WHERE id = ?')->execute([$trip['id'], $eventId]);
        return (int) $trip['id'];
    }

    /** Daños de la carga del viaje, de 0 a 1. */
    public function cargoDamage(int $tripId): float
    {
        $q = $this->db->prepare('SELECT cargo_damage FROM trips WHERE id = ?');
        $q->execute([$tripId]);
        return (float) $q->fetchColumn();
    }

    /** Camión de la web con el que se hizo el viaje; null si era del sistema. */
    public function truckId(int $tripId): ?int
    {
        $q = $this->db->prepare('SELECT truck_vehicle_id FROM trips WHERE id = ?');
        $q->execute([$tripId]);
        return ((int) $q->fetchColumn()) ?: null;
    }

    /** Lo que ha gastado el camión en el viaje. Los peajes incluyen los barcos y trenes. @return array{km:float, litres:float, toll_cents:int} */
    public function running(int $tripId): array
    {
        $q = $this->db->prepare('SELECT distance_km, fuel_used_l FROM trips WHERE id = ?');
        $q->execute([$tripId]);
        $t = $q->fetch();
        $q = $this->db->prepare("SELECT payload FROM telemetry_events WHERE trip_id = ? AND event_type IN ('tollgate', 'ferry', 'train')");
        $q->execute([$tripId]);
        $toll = 0;
        foreach ($q->fetchAll(\PDO::FETCH_COLUMN) as $payload) {
            $toll += (int) round(100 * min(2000.0, max(0.0, self::number(((array) json_decode($payload, true))['pay.amount'] ?? null))));
        }
        return ['km' => (float) $t['distance_km'], 'litres' => (float) $t['fuel_used_l'], 'toll_cents' => $toll];
    }

    /** ¿Se hizo con un camión propio o alquilado en la web? null si no llegó ninguna muestra y no se sabe. */
    public function ownTruck(int $tripId): ?bool
    {
        $q = $this->db->prepare('SELECT truck_vehicle_id, last_sample IS NULL AS blind FROM trips WHERE id = ?');
        $q->execute([$tripId]);
        $t = $q->fetch();
        return $t['truck_vehicle_id'] !== null ? true : ($t['blind'] ? null : false);
    }

    /** La entrega ha liquidado un trabajo de la bolsa. @param array{pay_cents:int, fuel_cents:int, toll_cents:int, wage_cents:?int} $paid */
    public function markPaid(int $tripId, int $jobId, array $paid): void
    {
        $this->db->prepare('UPDATE trips SET job_id = ?, paid_cents = ?, fuel_cents = ?, toll_cents = ?, wage_cents = ? WHERE id = ?')
            ->execute([$jobId, $paid['pay_cents'], $paid['fuel_cents'], $paid['toll_cents'], $paid['wage_cents'], $tripId]);
    }

    /** Actualiza el viaje en curso con una muestra del programa (llega una cada 5 s). */
    public function sample(int $playerId, int $gameTime, array $data): void
    {
        $trip = $this->current($playerId);
        if (!$trip || ($data['cargo'] ?? null) !== $trip['cargo_id'] || ($data['from'] ?? null) !== $trip['from_city'] || ($data['to'] ?? null) !== $trip['to_city']) {
            return;
        }
        $now = ['t' => $gameTime, 'truck' => self::text($data['truck_id'] ?? '', 80), 'odo' => self::number($data['odometer_km'] ?? null),
            'fuel' => self::number($data['fuel_l'] ?? null), 'damage' => min(1.0, max(0.0, self::number($data['cargo_damage'] ?? null)))];
        $last = $trip['last_sample'] ? (array) json_decode($trip['last_sample'], true) : null;
        $place = LiveMap::position($data) ? [(float) $data['x'], (float) $data['z']] : ($last['at'] ?? null);
        $now['at'] = $place;
        $now['point'] = $last['point'] ?? null;
        $now['odo0'] = $last['odo0'] ?? $now['odo'];
        $km = (float) $trip['distance_km'];
        $fuel = (float) $trip['fuel_used_l'];
        $drive = (int) $trip['drive_min'];
        $speed = min(999.0, max(0.0, self::number($data['speed_kmh'] ?? null)));

        foreach (self::PARTS as $what => $parts) {
            $now[$what . '_wear'] = self::wear($data[$what . '_wear'] ?? null, $parts);
            $now[$what . '_gain'] = $last[$what . '_gain'] ?? ($now[$what . '_wear'] ? array_fill_keys($parts, 0) : null);
        }

        // Si cambia de camión o carga una partida anterior, esta muestra solo sirve de nuevo punto de partida
        if ($last && $last['truck'] === $now['truck'] && $gameTime >= $last['t']) {
            $minutes = $gameTime - $last['t'];
            $moved = max(0.0, $now['odo'] - $last['odo']);
            $km += $moved < 2000 ? $moved : 0;
            if ($now['fuel'] >= $last['fuel'] + 1) {
                $this->derive($trip, 'refuel', $gameTime, ['litres' => round($now['fuel'] - $last['fuel'], 1)], static fn (array $d, array $new) => ['litres' => round($d['litres'] + $new['litres'], 1)]);
            } else {
                $fuel += max(0.0, $last['fuel'] - $now['fuel']);
            }
            if ($now['damage'] >= $last['damage'] + 0.002) {
                $this->derive($trip, 'cargo_damage', $gameTime, ['from' => $last['damage'], 'to' => $now['damage']], static fn (array $d, array $new) => ['from' => $d['from'], 'to' => $new['to']]);
            } else {
                $now['damage'] = $last['damage']; // los roces pequeños se suman hasta que se noten
            }
            foreach (self::PARTS as $what => $parts) {
                if (!$now[$what . '_wear'] || empty($last[$what . '_wear'])) {
                    continue; // el remolque se acaba de enganchar o el programa no envía este dato
                }
                $hit = [];
                foreach ($parts as $part) {
                    $rise = max(0.0, $now[$what . '_wear'][$part] - $last[$what . '_wear'][$part]);
                    $now[$what . '_gain'][$part] = round($now[$what . '_gain'][$part] + $rise, 5);
                    if ($rise >= self::KNOCK && $minutes < self::REST_MIN) {
                        $hit[$part] = round($rise, 5);
                    }
                }
                if ($hit) {
                    $this->derive($trip, $what . '_damage', $gameTime, ['parts' => $hit], static function (array $d, array $new): array {
                        foreach ($new['parts'] as $part => $rise) {
                            $d['parts'][$part] = round(($d['parts'][$part] ?? 0) + $rise, 5);
                        }
                        return $d;
                    });
                }
            }
            $still = $place && $last['at'] && hypot($place[0] - $last['at'][0], $place[1] - $last['at'][1]) < 100;
            if ($minutes >= self::REST_MIN && $moved < 1 && $still) {
                $this->derive($trip, 'rest', $gameTime, ['minutes' => $minutes]);
            } elseif ($moved > 0 && $minutes < self::REST_MIN) {
                $drive += $minutes;
            }
        }
        if ($place && (!$now['point'] || hypot($place[0] - $now['point'][0], $place[1] - $now['point'][1]) >= self::POINT_STEP)) {
            $now['point'] = $place;
            $this->db->prepare('INSERT INTO trip_points (trip_id, game_time_min, x, z) VALUES (?, ?, ?, ?)')->execute([$trip['id'], $gameTime, ...$place]);
        }
        $this->db->prepare(
            "UPDATE trips SET last_sample = ?, distance_km = ?, fuel_used_l = ?, drive_min = ?, cargo_damage = ?,
                    truck_damage = ?, trailer_damage = ?, started_game_min = IF(started_game_min = 0, ?, started_game_min), max_speed_kmh = GREATEST(max_speed_kmh, ?), truck = IF(? = '', truck, ?) WHERE id = ?"
        )->execute([json_encode($now), min(99999, $km), min(99999, $fuel), $drive, min(1, max(0, self::number($data['cargo_damage'] ?? null))),
            $now['truck_gain'] ? min(1, max($now['truck_gain'])) : null, $now['trailer_gain'] ? min(1, max($now['trailer_gain'])) : null, $gameTime, $speed, $truck = self::text($data['truck'] ?? '', 80), $truck, $trip['id']]);
    }

    // ------------------------------------------------------------------ Consultas

    /**
     * Una página del historial, del más reciente al más antiguo.
     *
     * @param ?string $filter incidents (con alguna incidencia), cancelled (sin entregar) o null
     * @return array{rows:list<array>, total:int}
     */
    public function history(int $playerId, ?string $filter, int $page): array
    {
        $where = match ($filter) {
            'incidents' => ' AND ' . self::hasIncident(),
            'cancelled' => " AND t.status IN ('cancelled', 'abandoned')",
            default => '',
        };
        $total = $this->db->prepare("SELECT COUNT(*) FROM trips t WHERE t.player_id = ?{$where}");
        $total->execute([$playerId]);
        $offset = max(0, $page - 1) * self::PAGE;
        $q = $this->db->prepare($this->select() . " WHERE t.player_id = ?{$where} ORDER BY t.id DESC LIMIT " . self::PAGE . " OFFSET {$offset}");
        $q->execute([$playerId]);
        return ['rows' => $q->fetchAll(), 'total' => (int) $total->fetchColumn()];
    }

    /** Un viaje del jugador; null si no existe o es de otro. */
    public function find(int $playerId, int $tripId): ?array
    {
        $q = $this->db->prepare($this->select() . ' WHERE t.player_id = ? AND t.id = ?');
        $q->execute([$playerId, $tripId]);
        return $q->fetch() ?: null;
    }

    /** Lo que pasó en el viaje, en orden. @return list<array{type:string, game_time:int, data:array, charged:?int}> */
    public function log(int $tripId): array
    {
        $q = $this->db->prepare(
            "SELECT event_type, game_time_min, payload, charged_cents FROM telemetry_events
             WHERE trip_id = ? AND event_type NOT IN ('job_started', 'job_delivered', 'job_cancelled', 'tacho_summary') ORDER BY game_time_min, id"
        );
        $q->execute([$tripId]);
        return array_map(static fn (array $r) => ['type' => $r['event_type'], 'game_time' => (int) $r['game_time_min'], 'data' => (array) json_decode($r['payload'], true),
            'charged' => $r['charged_cents'] === null ? null : (int) $r['charged_cents']], $q->fetchAll());
    }

    /** Recorrido en coordenadas del mapa de la web. @return list<array{0:float, 1:float, 2:int}> [x, y, minuto del juego] */
    public function track(int $tripId): array
    {
        $q = $this->db->prepare('SELECT x, z, game_time_min FROM trip_points WHERE trip_id = ? ORDER BY id');
        $q->execute([$tripId]);
        return array_map(static fn (array $r) => [...MapProjection::fromGame((float) $r['x'], (float) $r['z']), (int) $r['game_time_min']], $q->fetchAll());
    }

    /** Totales de la carrera del conductor. Los kilómetros y los daños son solo de lo entregado. */
    public function career(int $playerId): array
    {
        $q = $this->db->prepare(
            "SELECT COUNT(*) AS trips, COALESCE(SUM(status = 'delivered'), 0) AS delivered, COALESCE(SUM(status IN ('cancelled', 'abandoned')), 0) AS undelivered,
                    COALESCE(SUM(IF(status = 'delivered', distance_km, 0)), 0) AS km, COALESCE(MAX(IF(status = 'delivered', distance_km, 0)), 0) AS longest_km,
                    SUM(drive_min) AS drive_min, AVG(IF(status = 'delivered', truck_damage, NULL)) AS truck_damage, AVG(IF(status = 'delivered', cargo_damage, NULL)) AS damage,
                    COALESCE(SUM(status = 'delivered' AND due_game_min IS NOT NULL), 0) AS timed,
                    COALESCE(SUM(status = 'delivered' AND finished_game_min <= due_game_min), 0) AS on_time,
                    COUNT(DISTINCT IF(status = 'delivered', to_city, NULL)) AS cities, COALESCE(SUM(" . self::hasIncident() . "), 0) AS trips_with
             FROM trips t WHERE player_id = ?"
        );
        $q->execute([$playerId]);
        $career = $q->fetch();
        $q = $this->db->prepare(
            "SELECT COALESCE(SUM(e.event_type = 'fine'), 0) AS fines, COALESCE(SUM(e.event_type = 'tacho_infringement'), 0) AS infringements,
                    COALESCE(SUM(e.charged_cents), 0) AS fines_cents
             FROM telemetry_events e JOIN trips t ON t.id = e.trip_id WHERE t.player_id = ?"
        );
        $q->execute([$playerId]);
        return $career + $q->fetch();
    }

    /** Kilómetros acumulados tras cada entrega, para la gráfica de la trayectoria. @return list<float> */
    public function progress(int $playerId): array
    {
        $q = $this->db->prepare("SELECT distance_km FROM trips WHERE player_id = ? AND status = 'delivered' ORDER BY id");
        $q->execute([$playerId]);
        $sum = 0.0;
        $series = [0.0];
        foreach ($q->fetchAll(\PDO::FETCH_COLUMN) as $km) {
            $series[] = $sum += (float) $km;
        }
        return $series;
    }

    // ------------------------------------------------------------------ Interno

    /** Condición SQL: el viaje t llegó tarde o tiene alguna incidencia en su registro. */
    private static function hasIncident(): string
    {
        return "((t.status = 'delivered' AND COALESCE(t.finished_game_min > t.due_game_min, 0)) OR EXISTS (SELECT 1 FROM telemetry_events i WHERE i.trip_id = t.id AND i.event_type IN ('"
            . implode("', '", self::INCIDENTS) . "')))";
    }

    /** number es el orden del viaje en la carrera del jugador; las ciudades quedan vacías si la web no las conoce. */
    private function select(): string
    {
        return "SELECT t.*, (SELECT COUNT(*) FROM trips n WHERE n.player_id = t.player_id AND n.id <= t.id) AS number,
                       f.name AS from_name, f.name_en AS from_name_en, f.slug AS from_slug, f.lat AS from_lat, f.lon AS from_lon,
                       d.name AS to_name, d.name_en AS to_name_en, d.slug AS to_slug, d.lat AS to_lat, d.lon AS to_lon,
                       (SELECT COUNT(*) FROM telemetry_events e WHERE e.trip_id = t.id AND e.event_type = 'fine') AS fines,
                       (SELECT COUNT(*) FROM telemetry_events e WHERE e.trip_id = t.id AND e.event_type = 'tacho_infringement') AS infringements,
                       (SELECT COUNT(*) FROM telemetry_events e WHERE e.trip_id = t.id AND e.event_type = 'cargo_damage') AS cargo_hits,
                       (SELECT COUNT(*) FROM telemetry_events e WHERE e.trip_id = t.id AND e.event_type = 'truck_damage') AS truck_hits,
                       (SELECT COUNT(*) FROM telemetry_events e WHERE e.trip_id = t.id AND e.event_type = 'trailer_damage') AS trailer_hits
                FROM trips t LEFT JOIN cities f ON f.game_code = t.from_city LEFT JOIN cities d ON d.game_code = t.to_city";
    }

    private function current(int $playerId): ?array
    {
        $q = $this->db->prepare("SELECT * FROM trips WHERE player_id = ? AND status = 'in_progress' ORDER BY id DESC LIMIT 1");
        $q->execute([$playerId]);
        return $q->fetch() ?: null;
    }

    private function start(int $playerId, ?array $trip, int $gameTime, array $data): array
    {
        if ($trip) {
            // Al reabrir el juego a mitad de un porte, el plugin vuelve a avisar de que ha empezado: sigue siendo el mismo viaje
            $same = true;
            foreach (['cargo_id' => 'cargo.id', 'from_city' => 'source.city.id', 'from_company' => 'source.company.id', 'to_city' => 'destination.city.id', 'to_company' => 'destination.company.id'] as $column => $key) {
                $same = $same && $trip[$column] === self::text($data[$key] ?? '', 60);
            }
            if ($same) {
                return $trip;
            }
            $this->db->prepare("UPDATE trips SET status = 'abandoned', finished_game_min = ?, finished_at = NOW() WHERE id = ?")
                ->execute([max($gameTime, (int) $trip['started_game_min']), $trip['id']]);
        }
        return $this->open($playerId, $gameTime, $data);
    }

    private function open(int $playerId, int $gameTime, array $data): array
    {
        $count = static fn (string $k): ?int => is_numeric($data[$k] ?? null) && $data[$k] > 0 && $data[$k] < 0xFFFFFFFF ? (int) round((float) $data[$k]) : null;
        // En una entrega, delivery.time es lo que ha durado; al empezar, el minuto en que vence
        $delivery = isset($data['revenue']) || isset($data['cancel.penalty']);
        $this->db->prepare(
            'INSERT INTO trips (player_id, cargo_id, from_city, from_company, to_city, to_company, cargo_name, from_company_name, to_company_name,
                                mass_kg, planned_km, started_game_min, due_game_min) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$playerId, self::text($data['cargo.id'] ?? '', 60), self::text($data['source.city.id'] ?? '', 60), self::text($data['source.company.id'] ?? '', 60),
            self::text($data['destination.city.id'] ?? '', 60), self::text($data['destination.company.id'] ?? '', 60),
            self::text($data['cargo'] ?? '', 80), self::text($data['source.company'] ?? '', 80), self::text($data['destination.company'] ?? '', 80),
            $count('cargo.mass'), $count('planned_distance.km'), max(0, $gameTime - ($delivery ? (int) $count('delivery.time') : 0)), $delivery ? null : $count('delivery.time')]);
        return $this->current($playerId);
    }

    private function finish(array $trip, bool $delivered, int $gameTime, array $data): array
    {
        $int = static fn (mixed $v): ?int => is_numeric($v) ? (int) round(max(-2e9, min(2e9, (float) $v))) : null;
        // ETS2 da por intacta (0) la carga con daños pequeños, aunque las muestras los hayan ido contando: vale el mayor
        $known = array_filter([$trip['cargo_damage'], $data['cargo.damage'] ?? null], is_numeric(...));
        $damage = $known ? min(1.0, max(0.0, ...array_map(floatval(...), $known))) : null;
        $km = is_numeric($data['distance.km'] ?? null) ? min(10000.0, max(0.0, (float) $data['distance.km'])) : (float) $trip['distance_km'];
        // El plugin puede avisar del trabajo con el reloj del juego aún a cero: la entrega dice cuánto ha durado
        $start = (int) $trip['started_game_min'];
        if ($start === 0 && is_numeric($data['delivery.time'] ?? null) && $data['delivery.time'] > 0) {
            $start = max(0, $gameTime - (int) $data['delivery.time']);
        }
        $revenue = $delivered ? $int($data['revenue'] ?? null) : (is_numeric($data['cancel.penalty'] ?? null) ? -$int($data['cancel.penalty']) : null);
        $this->db->prepare(
            'UPDATE trips SET status = ?, started_game_min = ?, finished_game_min = ?, finished_at = NOW(), cargo_damage = ?, distance_km = ?, game_revenue = ?, xp = ? WHERE id = ?'
        )->execute([$delivered ? 'delivered' : 'cancelled', $start, max($gameTime, $start), $damage, $km, $revenue, $int($data['earned.xp'] ?? null), $trip['id']]);
        return $trip;
    }

    /** Apunta algo que ETS2 no avisa pero se ve en las muestras. Con $merge, amplía el último aviso si acaba de pasar. */
    private function derive(array $trip, string $type, int $gameTime, array $data, ?callable $merge = null): void
    {
        if ($merge) {
            $q = $this->db->prepare('SELECT id, payload FROM telemetry_events WHERE trip_id = ? AND event_type = ? AND game_time_min >= ? ORDER BY id DESC LIMIT 1');
            $q->execute([$trip['id'], $type, max(0, $gameTime - self::SAME_EVENT_MIN)]);
            if ($last = $q->fetch()) {
                $this->db->prepare('UPDATE telemetry_events SET payload = ? WHERE id = ?')->execute([json_encode($merge((array) json_decode($last['payload'], true), $data)), $last['id']]);
                return;
            }
        }
        $this->db->prepare('INSERT INTO telemetry_events (player_id, trip_id, event_type, game_time_min, payload) VALUES (?, ?, ?, ?, ?)')
            ->execute([$trip['player_id'], $trip['id'], $type, $gameTime, json_encode($data)]);
    }

    /** @return ?array<string, float> desgaste de cada pieza; null si no llega o viene mal */
    private static function wear(mixed $v, array $parts): ?array
    {
        return is_array($v) && array_is_list($v) && count($v) === count($parts)
            ? array_combine($parts, array_map(static fn (mixed $w): float => min(1.0, max(0.0, self::number($w))), $v)) : null;
    }

    private static function text(mixed $v, int $max): string
    {
        return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
    }

    private static function number(mixed $v): float
    {
        return is_int($v) || is_float($v) ? (float) $v : 0.0;
    }
}
