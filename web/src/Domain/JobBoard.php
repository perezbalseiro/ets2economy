<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Bolsa de trabajos del sistema. Cada ciudad mantiene unas cuantas ofertas abiertas que caducan;
 * el jugador solo ve las de la ciudad donde está y dentro de sus DLC.
 */
final class JobBoard
{
    public const OFFERS_PER_CITY = 8;
    public const OFFER_TTL_HOURS = 6;
    /** Velocidad media de largo recorrido (km/h) y margen del plazo. */
    public const AVG_KMH = 65;
    public const LATE_PENALTY = 0.20;
    /** Con el carnet C (rígidos) los portes son cortos. */
    public const C_MAX_KM = 600;
    /** Peso de cada carnet al sortear la carga: la mayoría de ofertas son accesibles para quien empieza. */
    private const LICENSE_WEIGHT = ['C' => 6, 'CE' => 4];

    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger)
    {
    }

    /** Ofertas abiertas en una ciudad, generando las que falten. */
    public function offersIn(string $city): array
    {
        $this->db->prepare("UPDATE jobs j JOIN job_legs l ON l.job_id = j.id AND l.seq = 1
                            SET j.status = 'cancelled'
                            WHERE j.status = 'open' AND j.issuer_type = 'system' AND l.from_city = ? AND j.offer_expires_at < NOW()")
            ->execute([$city]);
        $open = $this->query($city);
        if (count($open) < self::OFFERS_PER_CITY) {
            $this->generate($city, self::OFFERS_PER_CITY - count($open));
            $open = $this->query($city);
        }
        return $open;
    }

    private function query(string $city): array
    {
        $q = $this->db->prepare(
            "SELECT j.*, l.from_city, l.to_city, l.distance_km, l.from_company, l.to_company,
                    c.name AS cargo_name, c.name_en AS cargo_name_en, t.name AS to_name, t.name_en AS to_name_en, t.dlc AS to_dlc,
                    t.slug AS to_slug
             FROM jobs j JOIN job_legs l ON l.job_id = j.id AND l.seq = 1
             JOIN cargo_types c ON c.code = j.cargo JOIN cities t ON t.code = l.to_city
             WHERE j.status = 'open' AND l.from_city = ? ORDER BY j.reward_cents DESC"
        );
        $q->execute([$city]);
        return $q->fetchAll();
    }

    private function generate(string $from, int $n): void
    {
        $origin = $this->db->prepare('SELECT * FROM cities WHERE code = ?');
        $origin->execute([$from]);
        $o = $origin->fetch();
        if (!$o) {
            return;
        }
        $cities = $this->db->query('SELECT code, lat, lon FROM cities WHERE lat IS NOT NULL')->fetchAll();
        $cargos = $this->db->query('SELECT * FROM cargo_types')->fetchAll();
        // destinos entre 80 y 1.600 km, con preferencia por los cercanos (al principio se hacen trabajos cortos)
        $dest = [];
        foreach ($cities as $c) {
            $km = Geo::between($o, $c);
            if ($c['code'] !== $from && $km >= 80 && $km <= 1600) {
                $dest[] = [$c['code'], $km];
            }
        }
        if (!$dest) {
            return;
        }
        usort($dest, static fn ($a, $b) => $a[1] <=> $b[1]);
        $jobIns = $this->db->prepare(
            "INSERT INTO jobs (issuer_type, cargo, mass_kg, required_license, reward_cents, deadline_game_time_min, time_allowed_min, offer_expires_at)
             VALUES ('system', ?, ?, ?, ?, 0, ?, NOW() + INTERVAL " . self::OFFER_TTL_HOURS . " HOUR)"
        );
        $legIns = $this->db->prepare(
            'INSERT INTO job_legs (job_id, seq, from_company, from_city, to_company, to_city, distance_km) VALUES (?, 1, ?, ?, ?, ?, ?)'
        );
        $short = array_values(array_filter($dest, static fn ($d) => $d[1] <= self::C_MAX_KM)) ?: [$dest[0]];
        $bag = [];
        foreach ($cargos as $c) {
            $bag = array_merge($bag, array_fill(0, self::LICENSE_WEIGHT[$c['required_license']] ?? 1, $c));
        }
        for ($i = 0; $i < $n; $i++) {
            $cargo = $bag[array_rand($bag)];
            $pool = $cargo['required_license'] === 'C' ? $short : $dest;
            // sesgo hacia los destinos cercanos: índice cuadrático
            [$to, $km] = $pool[(int) floor((mt_rand() / mt_getrandmax()) ** 2 * count($pool))];
            $mass = random_int((int) $cargo['mass_min_kg'], (int) $cargo['mass_max_kg']);
            $reward = (int) round($km * (int) $cargo['rate_cents_km'] * (0.9 + mt_rand(0, 20) / 100) / 100) * 100;
            $jobIns->execute([$cargo['code'], $mass, $cargo['required_license'], max(5000, $reward), self::allowedMinutes($km)]);
            $id = (int) $this->db->lastInsertId();
            $legIns->execute([$id, 'system', $from, 'system', $to, $km]);
        }
    }

    /** Plazo: conducción a velocidad media + pausas de 45 min cada 4 h 30 + descanso de 11 h cada 9 h + 25 % de margen. */
    public static function allowedMinutes(int $km): int
    {
        $drive = $km / self::AVG_KMH * 60;
        $breaks = floor($drive / 270) * 45;
        $rests = floor($drive / 540) * 660;
        return (int) (ceil(($drive + $breaks + $rests) * 1.25 / 15) * 15) + 60;
    }

    public function active(int $playerId): ?array
    {
        $q = $this->db->prepare(
            "SELECT j.*, l.from_city, l.to_city, l.distance_km, c.name AS cargo_name, c.name_en AS cargo_name_en,
                    f.name AS from_name, f.name_en AS from_name_en, t.name AS to_name, t.name_en AS to_name_en
             FROM jobs j JOIN job_legs l ON l.job_id = j.id AND l.seq = 1 JOIN cargo_types c ON c.code = j.cargo
             JOIN cities f ON f.code = l.from_city JOIN cities t ON t.code = l.to_city
             WHERE j.assigned_player_id = ? AND j.status IN ('assigned','in_progress')"
        );
        $q->execute([$playerId]);
        return $q->fetch() ?: null;
    }

    public function accept(array $player, int $jobId): void
    {
        if ($player['active_job_id']) {
            throw new GameError('err.job_busy');
        }
        // El CAP es obligatorio para cualquier trabajo: es la primera misión de cada jugador.
        if (!in_array(Licenses::REQUIRED_FOR_JOBS, (new Players($this->db))->licenses((int) $player['id']), true)) {
            throw new GameError('err.cap_required');
        }
        $this->db->beginTransaction();
        try {
            $q = $this->db->prepare(
                "SELECT j.*, l.from_city, t.dlc AS to_dlc FROM jobs j JOIN job_legs l ON l.job_id = j.id AND l.seq = 1
                 JOIN cities t ON t.code = l.to_city WHERE j.id = ? FOR UPDATE"
            );
            $q->execute([$jobId]);
            $job = $q->fetch();
            if (!$job || $job['status'] !== 'open') {
                throw new GameError('err.job_gone');
            }
            if ($job['from_city'] !== $player['current_city']) {
                throw new GameError('err.job_elsewhere');
            }
            $players = new Players($this->db);
            if (!in_array($job['required_license'], $players->licenses((int) $player['id']), true)) {
                throw new GameError('err.job_license', ['code' => $job['required_license']]);
            }
            if (!$players->canUseDlc((int) $player['id'], $job['to_dlc'])) {
                throw new GameError('err.dlc_missing');
            }
            $deadline = (int) $player['game_time_min'] + (int) $job['time_allowed_min'];
            $this->db->prepare("UPDATE jobs SET status = 'assigned', assigned_player_id = ?, deadline_game_time_min = ? WHERE id = ?")
                ->execute([$player['id'], $deadline, $jobId]);
            $this->db->prepare('UPDATE job_legs SET driver_player_id = ?, started_game_time_min = ? WHERE job_id = ? AND seq = 1')
                ->execute([$player['id'], $player['game_time_min'], $jobId]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** Renunciar a un trabajo aceptado: vuelve a la bolsa y cuesta reputación. */
    public function abandon(array $player): void
    {
        $job = $this->active((int) $player['id']) ?? throw new GameError('err.job_none');
        $this->db->beginTransaction();
        $this->db->prepare("UPDATE jobs SET status = 'open', assigned_player_id = NULL, deadline_game_time_min = 0 WHERE id = ?")
            ->execute([$job['id']]);
        $this->db->prepare('UPDATE job_legs SET driver_player_id = NULL, started_game_time_min = NULL WHERE job_id = ?')->execute([$job['id']]);
        $this->db->prepare('UPDATE players SET reputation = reputation - 2 WHERE id = ?')->execute([$player['id']]);
        $this->db->commit();
    }

    /**
     * Liquida la entrega. En producción la confirmará la telemetría del cliente; en la alpha se puede simular
     * desde la web (tiempo de viaje a velocidad media, sin daños). Devuelve el pago en céntimos.
     */
    public function deliver(array $player, int $durationMin, float $cargoDamage = 0.0): array
    {
        $job = $this->active((int) $player['id']) ?? throw new GameError('err.job_none');
        $arrival = (int) $player['game_time_min'] + $durationMin;
        $late = $arrival > (int) $job['deadline_game_time_min'];
        $pay = (int) round((int) $job['reward_cents'] * ($late ? 1 - self::LATE_PENALTY : 1) * (1 - min(1.0, $cargoDamage)));
        $this->db->beginTransaction();
        try {
            $this->db->prepare("UPDATE jobs SET status = 'delivered' WHERE id = ?")->execute([$job['id']]);
            $this->db->prepare('UPDATE job_legs SET delivered_game_time_min = ?, cargo_damage = ? WHERE job_id = ? AND seq = 1')
                ->execute([$arrival, $cargoDamage, $job['id']]);
            $this->db->prepare(
                'UPDATE players SET current_city = ?, game_time_min = ?, driven_km = driven_km + ?, deliveries = deliveries + 1,
                 reputation = reputation + ? WHERE id = ?'
            )->execute([$job['to_city'], $arrival, $job['distance_km'], $late ? -1 : 1, $player['id']]);
            $this->ledger->post(
                "Porte #{$job['id']} {$job['from_city']} → {$job['to_city']}",
                [$this->ledger->account('player', (int) $player['id'], 'cash') => $pay, $this->ledger->account('system', null, 'jobs') => -$pay],
                'job', (int) $job['id'], $arrival
            );
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['pay_cents' => $pay, 'late' => $late, 'job' => $job];
    }
}
