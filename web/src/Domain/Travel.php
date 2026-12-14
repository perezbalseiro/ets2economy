<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Desplazamientos del jugador en transporte público. El coste y la duración dependen de la distancia y del medio;
 * la duración se descuenta del reloj de juego del jugador. Tarifas orientativas, a calibrar.
 */
final class Travel
{
    /** céntimos fijos, céntimos por km, km/h, minutos fijos (esperas, embarque), distancia mínima */
    public const MODES = [
        'bus'   => ['fixed' => 300,  'per_km' => 8,  'kmh' => 70,  'overhead' => 20,  'min_km' => 0],
        'train' => ['fixed' => 500,  'per_km' => 13, 'kmh' => 110, 'overhead' => 30,  'min_km' => 0],
        'plane' => ['fixed' => 4000, 'per_km' => 12, 'kmh' => 750, 'overhead' => 180, 'min_km' => 400],
    ];

    /** @return array{mode:string, distance_km:int, cost_cents:int, duration_min:int, available:bool} */
    public static function quote(string $mode, int $km): array
    {
        $m = self::MODES[$mode] ?? throw new GameError('err.travel_mode');
        return [
            'mode' => $mode,
            'distance_km' => $km,
            'cost_cents' => $m['fixed'] + $m['per_km'] * $km,
            'duration_min' => $m['overhead'] + (int) ceil($km / $m['kmh'] * 60),
            'available' => $km >= $m['min_km'],
        ];
    }

    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger)
    {
    }

    /** Mueve al jugador a otra ciudad cobrando el billete. */
    public function go(array $player, string $toCity, string $mode): array
    {
        if ($toCity === $player['current_city']) {
            throw new GameError('err.travel_same');
        }
        if ($player['active_job_id'] ?? null) {
            throw new GameError('err.travel_busy');
        }
        $exam = $this->db->prepare("SELECT 1 FROM license_exams WHERE player_id = ? AND status = 'in_progress'");
        $exam->execute([$player['id']]);
        if ($exam->fetchColumn()) {
            throw new GameError('err.exam_active');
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
        $this->db->beginTransaction();
        try {
            $cash = $this->ledger->account('player', (int) $player['id'], 'cash');
            if ($this->ledger->balanceForUpdate($cash) < $q['cost_cents']) {
                throw new GameError('err.no_money');
            }
            $this->db->prepare(
                'INSERT INTO player_trips (player_id, from_city, to_city, mode, distance_km, cost_cents, duration_min) VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([$player['id'], $from['code'], $to['code'], $mode, $q['distance_km'], $q['cost_cents'], $q['duration_min']]);
            $tripId = (int) $this->db->lastInsertId();
            $this->ledger->post(
                "Billete {$mode} {$from['code']} → {$to['code']}",
                [$cash => -$q['cost_cents'], $this->ledger->account('system', null, 'transport') => $q['cost_cents']],
                'trip', $tripId, (int) $player['game_time_min']
            );
            $this->db->prepare('UPDATE players SET current_city = ?, game_time_min = game_time_min + ? WHERE id = ?')
                ->execute([$to['code'], $q['duration_min'], $player['id']]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return $q + ['to' => $to];
    }

    private function city(string $code): array
    {
        $q = $this->db->prepare('SELECT * FROM cities WHERE code = ?');
        $q->execute([$code]);
        return $q->fetch() ?: throw new GameError('err.city_unknown');
    }
}
