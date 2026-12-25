<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Carnets y certificados: se compran pagando el curso si se cumple el requisito previo y los km mínimos.
 * Los de EXAM_LICENSES (el CAP) además piden un examen práctico: se paga la tasa y la siguiente entrega que se haga
 * en ETS2 es el examen. La primera de cada perfil la impone el juego, con un camión de empresa. Si hay un accidente,
 * el examen se suspende y hay que volver a pagar la tasa para repetirlo con otra entrega. La ciudad al azar que se
 * guarda al pagar solo la usa la simulación de la web.
 */
final class Licenses
{
    public const EXAM_LICENSES = ['CAP'];
    /** Sin este título no se puede aceptar ningún trabajo. */
    public const REQUIRED_FOR_JOBS = 'CAP';
    /** Distancia del trayecto del examen, provisional hasta que Jorge la concrete (config: exam_km => [min, max]). */
    public const EXAM_KM = [80, 250];

    /** Daño de la carga (0 a 1) a partir del cual cuenta como accidente: un roce al aparcar no suspende. */
    public const EXAM_MAX_DAMAGE = 0.10;

    private array $examKm;

    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger, ?array $examKm = null)
    {
        $this->examKm = $examKm ?: self::EXAM_KM;
    }

    public function activeExam(int $playerId): ?array
    {
        $q = $this->db->prepare(
            "SELECT e.*, f.name AS from_name, f.name_en AS from_name_en, f.slug AS from_slug,
                    t.name AS to_name, t.name_en AS to_name_en, t.slug AS to_slug
             FROM license_exams e JOIN cities f ON f.code = e.from_city JOIN cities t ON t.code = e.to_city
             WHERE e.player_id = ? AND e.status = 'in_progress' ORDER BY e.id DESC LIMIT 1"
        );
        $q->execute([$playerId]);
        return $q->fetch() ?: null;
    }

    /** @return array{attempts:int, failed:int} */
    public function examHistory(int $playerId, string $code): array
    {
        $q = $this->db->prepare("SELECT COUNT(*) AS attempts, COALESCE(SUM(status = 'failed'), 0) AS failed FROM license_exams WHERE player_id = ? AND license_code = ?");
        $q->execute([$playerId, $code]);
        $r = $q->fetch();
        return ['attempts' => (int) $r['attempts'], 'failed' => (int) $r['failed']];
    }

    /**
     * Por qué se suspendió el último examen. null si no se suspendió o si fue simulado.
     *
     * @return ?array{crashed:bool, damage:float} damage: daños de la carga, de 0 a 1
     */
    public function lastFailure(int $playerId): ?array
    {
        $q = $this->db->prepare('SELECT status, crashed, cargo_damage FROM license_exams WHERE player_id = ? AND finished_at IS NOT NULL ORDER BY id DESC LIMIT 1');
        $q->execute([$playerId]);
        $last = $q->fetch();
        return $last && $last['status'] === 'failed' && $last['cargo_damage'] !== null
            ? ['crashed' => (bool) $last['crashed'], 'damage' => (float) $last['cargo_damage']] : null;
    }

    /**
     * Termina el examen en curso. Aprobado: el jugador recibe el carnet y queda en la ciudad de destino.
     * Suspendido (accidente): no hay devolución de la tasa.
     */
    public function finishExam(array $player, bool $passed): array
    {
        $this->db->beginTransaction();
        try {
            $q = $this->db->prepare("SELECT * FROM license_exams WHERE player_id = ? AND status = 'in_progress' FOR UPDATE");
            $q->execute([$player['id']]);
            $exam = $q->fetch() ?: throw new GameError('err.exam_none');
            $this->closeExam((int) $player['id'], $exam, $passed);
            $this->db->commit();
            return $exam;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Resuelve el examen en curso con una entrega del juego. Se llama dentro de la transacción que guarda el evento.
     *
     * @param array $delivery datos del evento job_delivered
     * @param bool $crashed multa por accidente durante ese trabajo
     * @return ?bool aprobado o no; null si no había examen
     */
    public function examDelivery(int $playerId, array $delivery, bool $crashed): ?bool
    {
        $q = $this->db->prepare("SELECT * FROM license_exams WHERE player_id = ? AND status = 'in_progress' FOR UPDATE");
        $q->execute([$playerId]);
        if (!$exam = $q->fetch()) {
            return null;
        }
        // El trayecto real sustituye al de la simulación. Si la web no conoce una ciudad, el jugador se queda donde estaba
        $city = $this->db->prepare('SELECT code FROM cities WHERE game_code = ?');
        foreach (['from_city' => 'source.city.id', 'to_city' => 'destination.city.id'] as $column => $key) {
            $city->execute([is_string($delivery[$key] ?? null) ? $delivery[$key] : '']);
            $real[$column] = $city->fetchColumn() ?: $exam['from_city'];
        }
        $km = is_numeric($delivery['distance.km'] ?? null) ? (int) round(min(10000, max(0, (float) $delivery['distance.km']))) : 0;
        $damage = is_numeric($delivery['cargo.damage'] ?? null) ? min(1.0, max(0.0, (float) $delivery['cargo.damage'])) : 0.0;
        $this->db->prepare('UPDATE license_exams SET from_city = ?, to_city = ?, distance_km = ?, crashed = ?, cargo_damage = ? WHERE id = ?')
            ->execute([$real['from_city'], $real['to_city'], $km, (int) $crashed, $damage, $exam['id']]);
        $passed = !$crashed && $damage < self::EXAM_MAX_DAMAGE;
        $this->closeExam($playerId, ['to_city' => $real['to_city'], 'distance_km' => $km] + $exam, $passed);
        return $passed;
    }

    private function closeExam(int $playerId, array $exam, bool $passed): void
    {
        $this->db->prepare("UPDATE license_exams SET status = ?, finished_at = NOW() WHERE id = ?")
            ->execute([$passed ? 'passed' : 'failed', $exam['id']]);
        if ($passed) {
            $this->db->prepare('INSERT IGNORE INTO player_licenses (player_id, license_code) VALUES (?, ?)')->execute([$playerId, $exam['license_code']]);
            $this->db->prepare('UPDATE players SET current_city = ?, driven_km = driven_km + ? WHERE id = ?')
                ->execute([$exam['to_city'], $exam['distance_km'], $playerId]);
        }
    }

    /** Elige el destino del examen: una ciudad a la distancia indicada, dentro de los DLC del jugador. */
    private function examDestination(array $player): array
    {
        $from = $this->db->prepare('SELECT code, lat, lon FROM cities WHERE code = ?');
        $from->execute([$player['current_city']]);
        $from = $from->fetch() ?: throw new GameError('err.city_unknown');
        $players = new Players($this->db);
        [$min, $max] = $this->examKm;
        $best = null;
        $candidates = [];
        foreach ($this->db->query('SELECT code, lat, lon, dlc FROM cities WHERE lat IS NOT NULL')->fetchAll() as $c) {
            if ($c['code'] === $from['code'] || !$players->canUseDlc((int) $player['id'], $c['dlc'])) {
                continue;
            }
            $km = Geo::between($from, $c);
            if ($km >= $min && $km <= $max) {
                $candidates[] = [$c['code'], $km];
            }
            $gap = $km < $min ? $min - $km : $km - $max;
            if ($best === null || $gap < $best[2]) {
                $best = [$c['code'], $km, $gap];
            }
        }
        if ($candidates) {
            return $candidates[random_int(0, count($candidates) - 1)];
        }
        return $best ? [$best[0], $best[1]] : throw new GameError('err.exam_no_route');
    }

    /** Catálogo con el estado para un jugador (o sin jugador, para la parte pública). */
    public function catalog(?array $player = null): array
    {
        $rows = $this->db->query(
            "SELECT * FROM license_types
             ORDER BY FIELD(code, 'C', 'CAP', 'CE', 'ADR_BASIC', 'ADR_TANK', 'HEAVY', 'LONG_DIST') = 0,
                      FIELD(code, 'C', 'CAP', 'CE', 'ADR_BASIC', 'ADR_TANK', 'HEAVY', 'LONG_DIST'), min_km"
        )->fetchAll();
        $owned = $player ? (new Players($this->db))->licenses((int) $player['id']) : [];
        foreach ($rows as &$r) {
            $r['owned'] = in_array($r['code'], $owned, true);
            $r['exam'] = in_array($r['code'], self::EXAM_LICENSES, true);
            $r['blocked_by'] = null;
            if ($player && !$r['owned']) {
                if ($r['requires'] && !in_array($r['requires'], $owned, true)) {
                    $r['blocked_by'] = 'requires';
                } elseif ((int) $player['driven_km'] < (int) $r['min_km']) {
                    $r['blocked_by'] = 'km';
                }
            }
        }
        return $rows;
    }

    public function buy(array $player, string $code): void
    {
        $lic = null;
        foreach ($this->catalog($player) as $r) {
            if ($r['code'] === $code) {
                $lic = $r;
            }
        }
        if (!$lic) {
            throw new GameError('err.license_unknown');
        }
        if ($lic['owned']) {
            throw new GameError('err.license_owned');
        }
        if ($lic['blocked_by'] === 'requires') {
            throw new GameError('err.license_requires', ['code' => $lic['requires']]);
        }
        if ($lic['blocked_by'] === 'km') {
            throw new GameError('err.license_km', ['km' => (int) $lic['min_km']]);
        }
        $price = (int) round((float) $lic['price_eur'] * 100);
        $exam = in_array($code, self::EXAM_LICENSES, true);
        if ($exam && $this->activeExam((int) $player['id'])) {
            throw new GameError('err.exam_active');
        }
        if ($exam && $player['active_job_id']) {
            throw new GameError('err.job_busy');
        }
        $dest = $exam ? $this->examDestination($player) : null;
        $this->db->beginTransaction();
        try {
            $cash = $this->ledger->account('player', (int) $player['id'], 'cash');
            if ($this->ledger->balanceForUpdate($cash) < $price) {
                throw new GameError('err.no_money');
            }
            if ($exam) {
                $this->db->prepare('INSERT INTO license_exams (player_id, license_code, fee_cents, from_city, to_city, distance_km) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$player['id'], $code, $price, $player['current_city'], $dest[0], $dest[1]]);
            } else {
                $this->db->prepare('INSERT INTO player_licenses (player_id, license_code) VALUES (?, ?)')->execute([$player['id'], $code]);
            }
            if ($price > 0) {
                $this->ledger->post($exam ? "Tasa de examen {$code}" : "Curso {$code}",
                    [$cash => -$price, $this->ledger->account('system', null, 'training') => $price],
                    $exam ? 'license_exam' : 'license', null, (int) $player['game_time_min']);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
