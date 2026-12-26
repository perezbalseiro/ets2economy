<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

use Ets2Economy\Game\Freight;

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
    /** Portes nacionales: con el C son cortos y con el C+E llegan más lejos. Al extranjero o más allá hace falta Licenses::INTERNATIONAL. */
    public const C_MAX_KM = 400;
    public const CE_MAX_KM = 650;
    /** Parte de los portes de C+E que salen al extranjero o son de larga distancia. */
    private const INTERNATIONAL_SHARE = 0.4;
    /** Cuando no se conocen las empresas de la ciudad. */
    public const ANY_COMPANY = 'system';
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
                    t.slug AS to_slug, lt.name AS license_name, lt.name_en AS license_name_en
             FROM jobs j JOIN job_legs l ON l.job_id = j.id AND l.seq = 1 JOIN license_types lt ON lt.code = j.required_license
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
        $cities = $this->db->query('SELECT code, game_code, country_code, lat, lon FROM cities WHERE lat IS NOT NULL')->fetchAll();
        $cargos = $this->db->query('SELECT * FROM cargo_types WHERE active = 1')->fetchAll(\PDO::FETCH_UNIQUE);
        // destinos entre 80 y 1.600 km, con preferencia por los cercanos (al principio se hacen trabajos cortos)
        $dest = [];
        foreach ($cities as $c) {
            $km = Geo::between($o, $c);
            if ($c['code'] !== $from && $km >= 80 && $km <= 1600) {
                $dest[] = [$c['code'], $km, $c['game_code'], $c['country_code']];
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
        // Donde no hay ciudades del mismo país a esa distancia se cruza la frontera con el carnet normal
        $home = static fn (int $max): array => array_values(array_filter($dest, static fn ($d) => $d[1] <= $max && $d[3] === $o['country_code']))
            ?: array_values(array_filter($dest, static fn ($d) => $d[1] <= $max)) ?: [$dest[0]];
        $pools = ['C' => $home(self::C_MAX_KM), 'CE' => $home(self::CE_MAX_KM)];
        $abroad = array_values(array_filter($dest, static fn ($d) => $d[1] > self::CE_MAX_KM || $d[3] !== $o['country_code']));
        // Lo que sale de las empresas de la ciudad, por carnet. Si no se conocen, vale cualquier carga y la empresa se elige en la partida.
        $senders = [];
        foreach (Freight::companies($o['game_code']) as $company) {
            foreach (Freight::sends($company) as $code) {
                $senders[$code][] = $company;
            }
        }
        $byLicense = [];
        foreach ($cargos as $code => $c) {
            if (!$senders || isset($senders[$code])) {
                $byLicense[$c['required_license']][] = $code;
            }
        }
        if (!$byLicense) {
            return;
        }
        $bag = [];
        foreach (array_keys($byLicense) as $license) {
            $bag = array_merge($bag, array_fill(0, self::LICENSE_WEIGHT[$license] ?? 1, $license));
        }
        for ($i = 0; $i < $n; $i++) {
            $license = $bag[array_rand($bag)];
            $code = $byLicense[$license][array_rand($byLicense[$license])];
            $cargo = $cargos[$code];
            $sender = isset($senders[$code]) ? $senders[$code][array_rand($senders[$code])] : self::ANY_COMPANY;
            if ($license === 'CE' && $abroad && mt_rand() / mt_getrandmax() < self::INTERNATIONAL_SHARE) {
                $license = Licenses::INTERNATIONAL;
                $pool = $abroad;
            } else {
                $pool = $pools[$license] ?? $dest;
            }
            [$to, $km, $receiver] = $this->destination($pool, $code);
            $mass = (int) $cargo['mass_max_kg'];
            $rate = (int) $cargo['rate_cents_km'] * ($license === Licenses::INTERNATIONAL ? Economy::INTERNATIONAL_BONUS : 1);
            $freight = (int) round($km * $rate * (0.9 + mt_rand(0, 20) / 100) / 100) * 100;
            $jobIns->execute([$code, $mass, $license, max(Economy::MIN_FREIGHT_CENTS, $freight), self::allowedMinutes($km)]);
            $id = (int) $this->db->lastInsertId();
            $legIns->execute([$id, $sender, $from, $receiver, $to, $km]);
        }
    }

    /**
     * Destino con sesgo hacia los cercanos (índice cuadrático), a ser posible con una empresa que reciba esa carga.
     *
     * @param list<array{0:string, 1:int, 2:string, 3:string}> $pool por distancia: [ciudad, km, código del juego, país]
     * @return array{0:string, 1:int, 2:string} [ciudad, km, empresa]
     */
    private function destination(array $pool, string $cargo): array
    {
        for ($try = 0; $try < 30; $try++) {
            [$to, $km, $game] = $pool[min(count($pool) - 1, (int) floor((mt_rand() / mt_getrandmax()) ** 2 * count($pool)))];
            $takers = array_values(array_filter(Freight::companies($game), static fn (string $c) => in_array($cargo, Freight::receives($c), true)));
            if ($takers) {
                return [$to, $km, $takers[array_rand($takers)]];
            }
        }
        return [$to, $km, Freight::companies($game)[0] ?? self::ANY_COMPANY];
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
            "SELECT j.*, l.from_city, l.to_city, l.from_company, l.to_company, l.distance_km, c.name AS cargo_name, c.name_en AS cargo_name_en,
                    f.game_code AS from_game, t.game_code AS to_game,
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
                throw new GameError('err.job_license');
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

    /**
     * Trabajo activo si es el que dice el evento de telemetría: misma carga y mismas ciudades. Lo demás que se transporte en el juego
     * no lo ha dado la web y no cuenta.
     */
    public function matching(int $playerId, array $event): ?array
    {
        $job = $this->active($playerId);
        return $job !== null
            && ($event['cargo.id'] ?? null) === $job['cargo']
            && ($event['source.city.id'] ?? null) === $job['from_game']
            && ($event['destination.city.id'] ?? null) === $job['to_game'] ? $job : null;
    }

    /** El jugador lo ha cogido en ETS2 (in_progress) o lo ha cancelado allí y puede volver a cogerlo (assigned). */
    public function setStarted(int $jobId, bool $started): void
    {
        $this->db->prepare("UPDATE jobs SET status = ? WHERE id = ? AND status IN ('assigned', 'in_progress')")
            ->execute([$started ? 'in_progress' : 'assigned', $jobId]);
    }

    /** Apunta las empresas en las que ha quedado escrito en la partida. */
    public function setCompanies(int $jobId, string $from, string $to): void
    {
        $this->db->prepare('UPDATE job_legs SET from_company = ?, to_company = ? WHERE job_id = ? AND seq = 1')->execute([$from, $to, $jobId]);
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
     * Liquida la entrega que confirma la telemetría del cliente. Los km no los suma aquí: los apunta la telemetría.
     * Con camión propio o alquilado cobra el flete entero y paga el gasóleo y los peajes; con el de la empresa, su parte y sin gastos.
     * Si tiene empresa, cobra y paga ella, y al conductor le llega su parte del beneficio.
     * Si ya hay una transacción abierta, trabaja dentro de ella.
     *
     * @param ?array{km:float, litres:float, toll_cents:int} $trip lo medido en el viaje; null si no se siguió
     * @param ?bool $ownTruck si ha conducido su camión; null = el que tenga elegido en la web
     * @return array{pay_cents:int, fuel_cents:int, toll_cents:int, wage_cents:?int, late:bool, job:array}
     */
    public function deliver(array $player, int $durationMin, float $cargoDamage = 0.0, ?array $trip = null, ?bool $ownTruck = null): array
    {
        $job = $this->active((int) $player['id']) ?? throw new GameError('err.job_none');
        $arrival = (int) $player['game_time_min'] + $durationMin;
        $late = $arrival > (int) $job['deadline_game_time_min'];
        $ownTruck ??= self::ownTruck($player);
        $pay = (int) round(Economy::pay((int) $job['reward_cents'], $ownTruck) * ($late ? 1 - self::LATE_PENALTY : 1) * (1 - min(1.0, $cargoDamage)));
        $fuel = $ownTruck ? Economy::fuel($trip['km'] ?? (float) $job['distance_km'], $trip['litres'] ?? null) : 0;
        $toll = $ownTruck ? ($trip['toll_cents'] ?? 0) : 0;
        $own = !$this->db->inTransaction();
        if ($own) {
            $this->db->beginTransaction();
        }
        try {
            $this->db->prepare("UPDATE jobs SET status = 'delivered', paid_cents = ? WHERE id = ?")->execute([$pay, $job['id']]);
            $this->db->prepare('UPDATE job_legs SET delivered_game_time_min = ?, cargo_damage = ? WHERE job_id = ? AND seq = 1')
                ->execute([$arrival, $cargoDamage, $job['id']]);
            $this->db->prepare(
                'UPDATE players SET current_city = ?, game_time_min = ?, deliveries = deliveries + 1, reputation = reputation + ? WHERE id = ?'
            )->execute([$job['to_city'], $arrival, $late ? -1 : 1, $player['id']]);
            $wallets = (new Wallets($this->db, $this->ledger));
            $wallet = $wallets->business((int) $player['id']);
            $cash = $wallet['account'];
            $route = "#{$job['id']} {$job['from_city']} → {$job['to_city']}";
            $this->ledger->post("Porte {$route}", [$cash => $pay, $this->ledger->account('system', null, 'jobs') => -$pay], 'job', (int) $job['id'], $arrival);
            $banking = new Banking($this->db, $this->ledger);
            foreach (['fuel' => ['Gasóleo', $fuel], 'toll' => ['Peajes', $toll]] as $kind => [$name, $cents]) {
                if ($cents > 0) {
                    $this->ledger->post("{$name} {$route}", [$banking->payer($wallet['owner_type'], $wallet['owner_id'], $cents) => -$cents, $this->ledger->account('system', null, $kind) => $cents], $kind, (int) $job['id'], $arrival);
                }
            }
            if ($company = $wallets->company((int) $player['id'])) {
                $wage = Companies::wage($pay, $fuel + $toll, (int) $company['driver_share_pct']);
                if ($wage > 0) {
                    $this->ledger->post($route, [$cash => -$wage, $wallets->get((int) $player['id'], 'personal')['account'] => $wage], 'company_wage', (int) $job['id'], $arrival);
                }
            }
            if ($own) {
                $this->db->commit();
            }
        } catch (\Throwable $e) {
            if ($own) {
                $this->db->rollBack();
            }
            throw $e;
        }
        return ['pay_cents' => $pay, 'fuel_cents' => $fuel, 'toll_cents' => $toll, 'wage_cents' => $wage ?? null, 'late' => $late, 'job' => $job];
    }

    /** ¿Conduce un camión propio o alquilado? players.active_truck_id es el elegido en la web; vacío, el de la empresa. */
    public static function ownTruck(array $player): bool
    {
        return ($player['active_truck_id'] ?? null) !== null;
    }
}
