<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Estado de cada vehículo: desgaste por pieza, kilómetros, quién lo conduce e historial.
 *
 * El desgaste va de 0 a 1 y, como en ETS2, tiene una parte permanente (*_unfixable) que ninguna reparación quita: solo cambiar la
 * pieza. Sube por los golpes que cuenta el juego y por los kilómetros. La web manda: lo que se repare dentro de ETS2 no cuenta.
 */
final class VehicleState
{
    /** Piezas de cada tipo de vehículo, en el orden en que las envía el programa. */
    public const PARTS = ['truck' => ['engine', 'transmission', 'cabin', 'chassis', 'wheels'], 'trailer' => ['body', 'chassis', 'wheels']];
    /** Kilómetros en los que una pieza se gasta del todo sin ningún golpe. */
    public const KM_LIFE = [
        'truck' => ['engine' => 800000, 'transmission' => 700000, 'cabin' => 1000000, 'chassis' => 280000, 'wheels' => 100000],
        'trailer' => ['body' => 800000, 'chassis' => 400000, 'wheels' => 100000],
    ];
    /** Parte de cada desgaste nuevo que es permanente. Los neumáticos no se reparan: se cambian. */
    public const PERMANENT = 0.25;
    /** Kilómetros entre revisiones y cuánto más se gastan motor y caja (o el chasis de un remolque) si no se hacen. */
    public const SERVICE_KM = 30000;
    public const OVERDUE_FACTOR = 3;
    private const SERVICED = ['truck' => ['engine', 'transmission'], 'trailer' => ['chassis']];
    /** Lo que sube una pieza de una muestra a otra por un golpe; el desgaste normal es mucho más lento. */
    public const KNOCK = 0.002;
    /** Golpes con menos minutos de juego entre ellos se apuntan juntos. */
    private const SAME_KNOCK_MIN = 10;
    /** Con más tiempo de juego entre dos muestras (descansos) una subida no se puede dar por un golpe. */
    private const MAX_GAP_MIN = 30;
    /** El programa envía una muestra cada 5 s: pasado este tiempo, el jugador ya no está conduciendo. */
    private const DRIVING_MIN = 5;

    public function __construct(private readonly \PDO $db)
    {
    }

    // ------------------------------------------------------------------ Lectura

    /** Piezas de un vehículo según su tipo. @return list<string> */
    public static function parts(array $vehicle): array
    {
        return self::PARTS[$vehicle['kind'] === 'trailer' ? 'trailer' : 'truck'];
    }

    /** @return array<string, array{wear:float, unfixable:float}> desgaste de cada pieza de una fila de vehicles */
    public static function wear(array $vehicle): array
    {
        $out = [];
        foreach (self::parts($vehicle) as $part) {
            $out[$part] = ['wear' => (float) ($vehicle['wear_' . $part] ?? 0), 'unfixable' => (float) ($vehicle['wear_' . $part . '_unfixable'] ?? 0)];
        }
        return $out;
    }

    /** Kilómetros que faltan para la próxima revisión; negativo si se ha pasado. */
    public static function serviceIn(array $vehicle): int
    {
        return (int) $vehicle['last_service_km'] + self::SERVICE_KM - (int) $vehicle['odometer_km'];
    }

    /**
     * Lo que se conduce en ETS2, para escribirlo en la partida. NULL si el jugador no ha elegido ninguno o ya no puede usarlo:
     * entonces conduce el de la empresa del trabajo.
     *
     * @return array{truck:?array, trailer:?array} filas de vehicles, con 'wear' (ver wear())
     */
    public function forGame(int $playerId): array
    {
        $out = [];
        foreach (['truck', 'trailer'] as $kind) {
            $row = $this->active($playerId, $kind);
            $out[$kind] = $row ? $row + ['wear' => self::wear($row)] : null;
        }
        return $out;
    }

    /** Vehículo que conduce el jugador; null si no hay o ya no puede usarlo. */
    public function active(int $playerId, string $kind): ?array
    {
        $column = $kind === 'trailer' ? 'active_trailer_id' : 'active_truck_id';
        $q = $this->db->prepare("SELECT v.* FROM players p JOIN vehicles v ON v.id = p.{$column} WHERE p.id = ? AND " . self::usable());
        $q->execute([$playerId]);
        return $q->fetch() ?: null;
    }

    /** Condición SQL: el jugador p conduce el vehículo v, por ser suyo o tenerlo alquilado, y no está en venta. */
    private static function usable(): string
    {
        return "IF(v.renter_player_id IS NULL, v.owner_type = 'player' AND v.owner_id = p.id, v.renter_player_id = p.id)
                AND NOT EXISTS (SELECT 1 FROM vehicle_listings l WHERE l.vehicle_id = v.id AND l.status = 'active' AND v.renter_player_id IS NULL)";
    }

    /** Historial del vehículo, de lo más reciente a lo más antiguo. */
    public function history(int $vehicleId, int $limit = 50): array
    {
        $q = $this->db->prepare(
            'SELECT l.*, u.display_name AS driver_name FROM vehicle_log l LEFT JOIN players p ON p.id = l.driver_player_id LEFT JOIN users u ON u.id = p.user_id
             WHERE l.vehicle_id = ? ORDER BY l.id DESC LIMIT ' . max(1, min(500, $limit))
        );
        $q->execute([$vehicleId]);
        return array_map(static fn (array $r) => ['data' => $r['data'] === null ? [] : (array) json_decode($r['data'], true)] + $r, $q->fetchAll());
    }

    // ------------------------------------------------------------------ Quién lo conduce

    /** Elige con qué camión o remolque se conduce en ETS2. @throws GameError */
    public function drive(int $playerId, int $vehicleId): void
    {
        $q = $this->db->prepare('SELECT v.kind, COALESCE(v.garage_city = p.current_city, 1) AS here
                                 FROM vehicles v JOIN players p ON p.id = ? WHERE v.id = ? AND ' . self::usable());
        $q->execute([$playerId, $vehicleId]);
        $v = $q->fetch() ?: throw new GameError('err.vehicle_not_usable');
        if (!$v['here']) {
            throw new GameError('err.vehicle_elsewhere');
        }
        $this->setActive($playerId, $v['kind'], $vehicleId);
    }

    /** Vuelve a conducir el vehículo de la empresa del trabajo. @throws GameError */
    public function park(int $playerId, string $kind): void
    {
        $this->setActive($playerId, $kind, null);
    }

    private function setActive(int $playerId, string $kind, ?int $vehicleId): void
    {
        if ($this->driving($playerId)) {
            throw new GameError('err.vehicle_on_trip');
        }
        $column = $kind === 'trailer' ? 'active_trailer_id' : 'active_truck_id';
        $this->db->prepare("UPDATE players SET {$column} = ? WHERE id = ?")->execute([$vehicleId, $playerId]);
    }

    /** Recién comprado o alquilado: si el jugador no conducía ninguno, pasa a conducir este. */
    public function adopt(int $playerId, int $vehicleId): void
    {
        $this->db->prepare(
            "UPDATE players p JOIN vehicles v ON v.id = ? SET p.active_truck_id = IF(v.kind = 'truck', COALESCE(p.active_truck_id, v.id), p.active_truck_id),
                    p.active_trailer_id = IF(v.kind = 'trailer', COALESCE(p.active_trailer_id, v.id), p.active_trailer_id)
             WHERE p.id = ? AND COALESCE(v.garage_city = p.current_city, 1)"
        )->execute([$vehicleId, $playerId]);
    }

    /** Los vehículos que conduce el jugador están donde él: se llama cada vez que llega a una ciudad con ellos. */
    public function follow(int $playerId): void
    {
        $this->db->prepare('UPDATE vehicles v JOIN players p ON v.id IN (p.active_truck_id, p.active_trailer_id) SET v.garage_city = p.current_city WHERE p.id = ?')
            ->execute([$playerId]);
    }

    /** El jugador se va en transporte público: lo que conducía se queda aparcado donde está. */
    public function leaveBehind(int $playerId): void
    {
        $this->db->prepare('UPDATE players SET active_truck_id = NULL, active_trailer_id = NULL WHERE id = ?')->execute([$playerId]);
    }

    /** Al venderlo, anunciarlo, alquilarlo o devolverlo, quien lo conducía deja de hacerlo. @throws GameError si está en marcha con él */
    public function release(int $vehicleId): void
    {
        $q = $this->db->prepare('SELECT id FROM players WHERE active_truck_id = ? OR active_trailer_id = ?');
        $q->execute([$vehicleId, $vehicleId]);
        foreach ($q->fetchAll(\PDO::FETCH_COLUMN) as $playerId) {
            if ($this->driving((int) $playerId)) {
                throw new GameError('err.vehicle_on_trip');
            }
        }
        $this->db->prepare('UPDATE players SET active_truck_id = NULL WHERE active_truck_id = ?')->execute([$vehicleId]);
        $this->db->prepare('UPDATE players SET active_trailer_id = NULL WHERE active_trailer_id = ?')->execute([$vehicleId]);
        // El siguiente conductor lo lleva en otra partida, con otro reloj
        $this->db->prepare('UPDATE vehicles SET game_sample = NULL WHERE id = ?')->execute([$vehicleId]);
    }

    /** ¿Lleva ahora mismo un trabajo en ETS2? */
    public function driving(int $playerId): bool
    {
        $q = $this->db->prepare("SELECT 1 FROM trips t JOIN player_live l ON l.player_id = t.player_id
                                 WHERE t.player_id = ? AND t.status = 'in_progress' AND l.updated_at > NOW() - INTERVAL " . self::DRIVING_MIN . ' MINUTE LIMIT 1');
        $q->execute([$playerId]);
        return (bool) $q->fetchColumn();
    }

    // ------------------------------------------------------------------ Cambios de estado

    /**
     * Muestra del programa: reconoce el vehículo por su matrícula y le suma los kilómetros y el desgaste nuevos. Con otra matrícula
     * (o ninguna) se conduce un vehículo del sistema y no hay nada que apuntar.
     */
    public function sample(int $playerId, int $gameTime, array $data): void
    {
        foreach (['truck', 'trailer'] as $kind) {
            $plate = self::plate($data[$kind . '_plate'] ?? null);
            $wear = self::sampleWear($data[$kind . '_wear'] ?? null, self::PARTS[$kind]);
            $odometer = $data['odometer_km'] ?? null;
            if ($plate === '' || $wear === null || !is_numeric($odometer)) {
                continue;
            }
            $vehicle = $this->active($playerId, $kind);
            if ($vehicle === null || self::plate($vehicle['plate']) !== $plate) {
                continue;
            }
            $trip = isset($data['cargo']) ? $this->markTrip($playerId, $kind, (int) $vehicle['id']) : null;
            $last = $vehicle['game_sample'] === null ? null : json_decode($vehicle['game_sample'], true);
            // El remolque no tiene cuentakilómetros: hace los del camión que tira de él
            $tractor = $kind === 'trailer' ? self::plate($data['truck_plate'] ?? null) : '';
            $written = $last['written'] ?? null;
            $odo = $kind === 'truck' ? (float) $odometer : null;
            if ($written !== null && self::distance($written, $odo, $wear) < self::distance($last, $odo, $wear)) {
                // El juego acaba de cargar lo que escribió la web: la diferencia con la muestra anterior no es un golpe ni un viaje
                $last = null;
                $written = null;
            }
            $sample = ['t' => $gameTime, 'odo' => (float) $odometer, 'wear' => $wear, 'tractor' => $tractor, 'km' => 0.0];
            if ($written !== null) {
                $sample['written'] = $written;
            }
            $km = 0.0;
            // Si se carga una partida anterior o se engancha a otro camión, esta muestra solo sirve de nuevo punto de partida
            if ($last && $gameTime >= $last['t'] && $tractor === $last['tractor'] && $odometer >= $last['odo'] && $odometer - $last['odo'] < 2000) {
                $km = $odometer - $last['odo'];
                $rise = $hit = [];
                foreach ($wear as $part => $now) {
                    $rise[$part] = max(0.0, $now - $last['wear'][$part]);
                    if ($rise[$part] >= self::KNOCK && $gameTime - $last['t'] < self::MAX_GAP_MIN) {
                        $hit[$part] = round($rise[$part], 5);
                    }
                }
                // Los kilómetros del cuentakilómetros son enteros: lo que sobra queda para la siguiente muestra
                $sample['km'] = $last['km'] + $km;
                $whole = (int) floor($sample['km']);
                $sample['km'] -= $whole;
                $this->age($vehicle, $km, $whole, $rise);
                if ($hit) {
                    $this->knock($vehicle, $playerId, $trip, $gameTime, $hit);
                }
            }
            $this->db->prepare('UPDATE vehicles SET game_sample = ? WHERE id = ?')->execute([json_encode($sample), $vehicle['id']]);
        }
    }

    /**
     * La web acaba de preparar una partida con este vehículo. El juego seguirá mandando muestras de la anterior hasta que la cargue,
     * así que se apunta lo escrito para reconocer el cambio cuando llegue.
     */
    public function written(int $vehicleId): void
    {
        $q = $this->db->prepare('SELECT * FROM vehicles WHERE id = ?');
        $q->execute([$vehicleId]);
        $vehicle = $q->fetch();
        if (!$vehicle || $vehicle['game_sample'] === null) {
            return; // la primera muestra ya es punto de partida
        }
        $sample = json_decode($vehicle['game_sample'], true);
        $sample['written'] = ['odo' => (float) $vehicle['odometer_km'], 'wear' => array_column(self::wear($vehicle), 'wear')];
        $sample['written']['wear'] = array_combine(self::parts($vehicle), $sample['written']['wear']);
        $this->db->prepare('UPDATE vehicles SET game_sample = ? WHERE id = ?')->execute([json_encode($sample), $vehicleId]);
    }

    /** Cuánto se parece una muestra a un estado: un kilómetro pesa como una milésima de desgaste. Los de un remolque no se comparan. */
    private static function distance(array $state, ?float $odometer, array $wear): float
    {
        $d = $odometer === null ? 0.0 : abs($odometer - $state['odo']) / 1000;
        foreach ($wear as $part => $w) {
            $d += abs($w - $state['wear'][$part]);
        }
        return $d;
    }

    /**
     * Desgaste de unos kilómetros. De cada pieza cuenta lo mayor entre lo que le tocaría por kilómetros y lo que ha subido en el juego,
     * que ya incluye su propio desgaste: sumar los dos lo contaría dos veces.
     *
     * @param array<string, float> $rise subida de cada pieza en el juego
     */
    private function age(array $vehicle, float $km, int $odometer, array $rise = []): void
    {
        $kind = $vehicle['kind'] === 'trailer' ? 'trailer' : 'truck';
        $gain = self::kmWear($kind, $km, self::serviceIn($vehicle) < 0);
        foreach ($rise as $part => $r) {
            $gain[$part] = max($gain[$part], $r);
        }
        $set = ['odometer_km = odometer_km + ?'];
        $args = [$odometer];
        foreach ($gain as $part => $g) {
            $set[] = "wear_{$part} = LEAST(1, wear_{$part} + ?)";
            $args[] = $g;
            if ($part !== 'wheels') {
                $set[] = "wear_{$part}_unfixable = LEAST(1, wear_{$part}_unfixable + ?)";
                $args[] = $g * self::PERMANENT;
            }
        }
        $this->db->prepare('UPDATE vehicles SET ' . implode(', ', $set) . ' WHERE id = ?')->execute([...$args, $vehicle['id']]);
    }

    /** Desgaste normal de cada pieza en unos kilómetros. @return array<string, float> */
    public static function kmWear(string $kind, float $km, bool $overdue): array
    {
        $out = [];
        foreach (self::KM_LIFE[$kind] as $part => $life) {
            $out[$part] = $km / $life * ($overdue && in_array($part, self::SERVICED[$kind], true) ? self::OVERDUE_FACTOR : 1);
        }
        return $out;
    }

    /** Repara: el desgaste baja a su parte permanente. Los neumáticos no se reparan. @param list<string> $parts */
    public function repair(int $vehicleId, array $parts): void
    {
        $parts = array_diff(array_intersect($parts, ['engine', 'transmission', 'cabin', 'body', 'chassis']), ['wheels']);
        if ($parts) {
            $this->db->prepare('UPDATE vehicles SET ' . implode(', ', array_map(static fn ($p) => "wear_{$p} = LEAST(wear_{$p}, wear_{$p}_unfixable)", $parts)) . ' WHERE id = ?')
                ->execute([$vehicleId]);
        }
    }

    /** Pieza nueva (engine, transmission, cabin, body, chassis o wheels): sin desgaste ninguno. */
    public function renew(int $vehicleId, string $part): void
    {
        if (!in_array($part, ['engine', 'transmission', 'cabin', 'body', 'chassis', 'wheels'], true)) {
            throw new \InvalidArgumentException("Pieza desconocida: {$part}");
        }
        $this->db->prepare("UPDATE vehicles SET wear_{$part} = 0" . ($part === 'wheels' ? '' : ", wear_{$part}_unfixable = 0") . ' WHERE id = ?')->execute([$vehicleId]);
    }

    public function service(int $vehicleId): void
    {
        $this->db->prepare('UPDATE vehicles SET last_service_km = odometer_km WHERE id = ?')->execute([$vehicleId]);
    }

    /**
     * Apunta algo en el historial del vehículo.
     *
     * @param string $kind damage, fine, repair, renew, service, charge (golpes cobrados al conductor) o upgrade (Tienda)
     */
    public function log(int $vehicleId, string $kind, array $data = [], ?int $costCents = null, ?int $driverId = null, ?int $tripId = null, ?int $gameTime = null): void
    {
        $this->db->prepare(
            'INSERT INTO vehicle_log (vehicle_id, driver_player_id, trip_id, kind, odometer_km, game_time_min, cost_cents, data)
             SELECT id, ?, ?, ?, odometer_km, ?, ?, ? FROM vehicles WHERE id = ?'
        )->execute([$driverId, $tripId, $kind, $gameTime, $costCents, $data ? json_encode($data, JSON_UNESCAPED_UNICODE) : null, $vehicleId]);
    }

    /** Multa puesta en ETS2: queda en el camión con el que se hizo el viaje, si es de la web. */
    public function fine(int $playerId, ?int $tripId, int $gameTime, string $offence, int $cents): void
    {
        if ($tripId === null) {
            return;
        }
        $q = $this->db->prepare('SELECT truck_vehicle_id FROM trips WHERE id = ? AND truck_vehicle_id IS NOT NULL');
        $q->execute([$tripId]);
        if ($id = $q->fetchColumn()) {
            $this->log((int) $id, 'fine', ['offence' => mb_substr($offence, 0, 40)], $cents, $playerId, $tripId, $gameTime);
        }
    }

    // ------------------------------------------------------------------ Interno

    private function knock(array $vehicle, int $playerId, ?int $tripId, int $gameTime, array $hit): void
    {
        $q = $this->db->prepare("SELECT id, data FROM vehicle_log WHERE vehicle_id = ? AND kind = 'damage' AND driver_player_id = ? AND trip_id <=> ?
                                 AND game_time_min BETWEEN ? AND ? ORDER BY id DESC LIMIT 1");
        $q->execute([$vehicle['id'], $playerId, $tripId, max(0, $gameTime - self::SAME_KNOCK_MIN), $gameTime]);
        if (!$last = $q->fetch()) {
            $this->log((int) $vehicle['id'], 'damage', ['parts' => $hit], null, $playerId, $tripId, $gameTime);
            return;
        }
        $parts = (array) (json_decode($last['data'], true)['parts'] ?? []);
        foreach ($hit as $part => $rise) {
            $parts[$part] = round(($parts[$part] ?? 0) + $rise, 5);
        }
        $this->db->prepare('UPDATE vehicle_log SET data = ? WHERE id = ?')->execute([json_encode(['parts' => $parts]), $last['id']]);
    }

    /** Deja dicho en el viaje en curso con qué vehículo de la web se hace. */
    private function markTrip(int $playerId, string $kind, int $vehicleId): ?int
    {
        $q = $this->db->prepare("SELECT id, {$kind}_vehicle_id AS vehicle FROM trips WHERE player_id = ? AND status = 'in_progress' ORDER BY id DESC LIMIT 1");
        $q->execute([$playerId]);
        if (!$trip = $q->fetch()) {
            return null;
        }
        if ($trip['vehicle'] === null) {
            $this->db->prepare("UPDATE trips SET {$kind}_vehicle_id = ? WHERE id = ?")->execute([$vehicleId, $trip['id']]);
        }
        return (int) $trip['id'];
    }

    /** Matrícula sin espacios ni país ("1234 BCD|spain" en la partida). */
    public static function plate(mixed $plate): string
    {
        return is_string($plate) ? (string) preg_replace('/[^A-Z0-9]/', '', strtoupper(strip_tags(explode('|', $plate)[0]))) : '';
    }

    /** @return ?array<string, float> */
    private static function sampleWear(mixed $v, array $parts): ?array
    {
        return is_array($v) && array_is_list($v) && count($v) === count($parts)
            ? array_combine($parts, array_map(static fn ($w): float => is_int($w) || is_float($w) ? min(1.0, max(0.0, (float) $w)) : 0.0, $v)) : null;
    }
}
