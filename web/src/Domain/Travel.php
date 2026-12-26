<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Desplazamientos del jugador sin carga, en transporte público o con su camión. El coste y la duración dependen de la distancia y
 * del medio; la duración se descuenta del reloj de juego del jugador. Un billete cuesta unas tres veces el gasóleo del mismo viaje
 * (Economy::fuel, 43 céntimos por km). En transporte público, el camión se queda donde estaba.
 */
final class Travel
{
    /** céntimos fijos, céntimos por km, km/h, minutos fijos (esperas, embarque), distancia mínima */
    public const MODES = [
        'bus'   => ['fixed' => 300,  'per_km' => 110, 'kmh' => 70,  'overhead' => 20,  'min_km' => 0],
        'train' => ['fixed' => 500,  'per_km' => 130, 'kmh' => 110, 'overhead' => 30,  'min_km' => 0],
        'plane' => ['fixed' => 4000, 'per_km' => 150, 'kmh' => 750, 'overhead' => 180, 'min_km' => 400],
        // Con el camión propio o alquilado: solo el gasóleo
        'truck' => ['fixed' => 0,    'per_km' => Economy::FUEL_L_KM * Economy::FUEL_CENTS_L, 'kmh' => 70, 'overhead' => 0, 'min_km' => 0],
    ];

    /** Distancia al centro de la ciudad, en unidades del mapa (unos 5 km), a la que se da por hecho el viaje en vacío. */
    private const ARRIVED = 5.0;
    /** Al volante, cada 9 horas toca parar 45 minutos y dormir 11 horas. */
    public const DRIVE_MIN = 540;
    public const REST_MIN = 705;

    /** @return array{mode:string, distance_km:int, cost_cents:int, duration_min:int, available:bool} */
    public static function quote(string $mode, int $km): array
    {
        $m = self::MODES[$mode] ?? throw new GameError('err.travel_mode');
        $moving = (int) ceil($km / $m['kmh'] * 60);
        return [
            'mode' => $mode,
            'distance_km' => $km,
            'cost_cents' => (int) round($m['fixed'] + $m['per_km'] * $km),
            'duration_min' => $m['overhead'] + $moving + ($mode === 'truck' ? intdiv(max(0, $moving - 1), self::DRIVE_MIN) * self::REST_MIN : 0),
            'available' => $km >= $m['min_km'],
        ];
    }

    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger)
    {
    }

    /**
     * Mueve al jugador a otra ciudad en transporte público, cobrando el billete. Con su camión solo empieza el viaje: lo conduce él en
     * ETS2 y termina en reach(). Devuelve el presupuesto con 'to'.
     */
    public function go(array $player, string $toCity, string $mode): array
    {
        if ($toCity === $player['current_city']) {
            throw new GameError('err.travel_same');
        }
        $state = new VehicleState($this->db);
        if (($player['active_job_id'] ?? null) || $state->driving((int) $player['id'])) {
            throw new GameError('err.travel_busy');
        }
        $from = $this->city($player['current_city']);
        $to = $this->city($toCity);
        if (!(new Players($this->db))->canUseDlc((int) $player['id'], $to['dlc'])) {
            throw new GameError('err.dlc_missing');
        }
        $q = self::quote($mode, Geo::between($from, $to));
        if (!$q['available']) {
            throw new GameError('err.travel_too_short');
        }
        if ($mode === 'truck' && $state->active((int) $player['id'], 'truck') === null) {
            throw new GameError('err.travel_no_truck');
        }
        $this->db->beginTransaction();
        try {
            $cash = $this->ledger->account('player', (int) $player['id'], 'cash');
            if ($this->ledger->balanceForUpdate($cash) < $q['cost_cents']) {
                throw new GameError('err.no_money');
            }
            if ($mode === 'truck') {
                $this->db->prepare('UPDATE players SET empty_trip_to = ? WHERE id = ?')->execute([$to['code'], $player['id']]);
            } else {
                $this->arrive($player, $from, $to, $q);
                $state->leaveBehind((int) $player['id']);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return $q + ['to' => $to];
    }

    /** Deja a medias el viaje en vacío: el jugador sigue en la ciudad de la que salió. */
    public function cancel(int $playerId): void
    {
        $this->db->prepare('UPDATE players SET empty_trip_to = NULL WHERE id = ?')->execute([$playerId]);
    }

    /**
     * Muestra del programa: termina el viaje en vacío si el jugador ha llegado con su camión. Se le cobra el gasóleo del trayecto; los
     * kilómetros y el desgaste ya los apunta VehicleState con lo que conduce de verdad.
     */
    public function reach(array $player, array $data): bool
    {
        if (($player['empty_trip_to'] ?? null) === null || isset($data['cargo'])) {
            return false;
        }
        $truck = (new VehicleState($this->db))->active((int) $player['id'], 'truck');
        $pos = LiveMap::position($data);
        if ($truck === null || $pos === null || VehicleState::plate($truck['plate']) !== VehicleState::plate($data['truck_plate'] ?? null)) {
            return false;
        }
        $to = $this->city($player['empty_trip_to']);
        $city = MapProjection::point((float) $to['lat'], (float) $to['lon']);
        if (hypot($pos[0] - $city[0], $pos[1] - $city[1]) > self::ARRIVED) {
            return false;
        }
        $from = $this->city($player['current_city']);
        $this->db->beginTransaction();
        try {
            // Solo la primera muestra de la llegada lo cobra, aunque entren dos a la vez
            $q = $this->db->prepare('UPDATE players SET empty_trip_to = NULL WHERE id = ? AND empty_trip_to = ?');
            $q->execute([$player['id'], $to['code']]);
            if ($q->rowCount() === 1) {
                $this->arrive($player, $from, $to, self::quote('truck', Geo::between($from, $to)));
                (new VehicleState($this->db))->follow((int) $player['id']);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return true;
    }

    /** Apunta el viaje, lo cobra y deja al jugador en la ciudad, con el reloj adelantado. */
    private function arrive(array $player, array $from, array $to, array $q): void
    {
        $this->db->prepare(
            'INSERT INTO player_trips (player_id, from_city, to_city, mode, distance_km, cost_cents, duration_min) VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$player['id'], $from['code'], $to['code'], $q['mode'], $q['distance_km'], $q['cost_cents'], $q['duration_min']]);
        $tripId = (int) $this->db->lastInsertId();
        $truck = $q['mode'] === 'truck';
        $this->ledger->post(
            ($truck ? 'Gasóleo' : "Billete {$q['mode']}") . " {$from['code']} → {$to['code']}",
            [$this->ledger->account('player', (int) $player['id'], 'cash') => -$q['cost_cents'],
                $this->ledger->account('system', null, $truck ? 'fuel' : 'transport') => $q['cost_cents']],
            'trip', $tripId, (int) $player['game_time_min']
        );
        $this->db->prepare('UPDATE players SET current_city = ?, empty_trip_to = NULL, game_time_min = game_time_min + ? WHERE id = ?')
            ->execute([$to['code'], $q['duration_min'], $player['id']]);
    }

    private function city(string $code): array
    {
        $q = $this->db->prepare('SELECT * FROM cities WHERE code = ?');
        $q->execute([$code]);
        return $q->fetch() ?: throw new GameError('err.city_unknown');
    }
}
