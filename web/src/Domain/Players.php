<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/** Alta de jugadores y consultas comunes sobre su estado. Lo usan la web y la API. */
final class Players
{
    /** @var array<int, array{codes:list<string>, known:bool}> DLC ya leídos: las listas de ciudades y piezas preguntan una vez por fila */
    private array $dlcs = [];

    public function __construct(private readonly \PDO $db)
    {
    }

    /**
     * Crea usuario, jugador (carnet de inicio, residencia = sede) y cuenta de caja con los fondos iniciales.
     * @throws GameError
     */
    public function register(string $email, string $password, string $name, string $city, int $startingCash, string $locale = 'es',
                             bool $pwnedCheck = false): array
    {
        $email = filter_var(trim($email), FILTER_VALIDATE_EMAIL);
        $name = trim($name);
        if (!$email) {
            throw new GameError('err.email');
        }
        if (!preg_match('/^[\p{L}\p{N} _.-]{3,40}$/u', $name)) {
            throw new GameError('err.name');
        }
        \Ets2Economy\Security\Passwords::check($password, (string) $email, $name, $pwnedCheck);
        $this->checkResidence($city);

        $this->db->beginTransaction();
        try {
            $this->db->prepare('INSERT INTO users (email, password_hash, display_name, locale) VALUES (?, ?, ?, ?)')
                ->execute([strtolower($email), \Ets2Economy\Security\Passwords::hash($password), $name, $locale === 'en' ? 'en' : 'es']);
            $userId = (int) $this->db->lastInsertId();
            $this->db->prepare('INSERT INTO players (user_id, residence_city, current_city) VALUES (?, ?, ?)')
                ->execute([$userId, $city, $city]);
            $playerId = (int) $this->db->lastInsertId();
            $this->grantStart($playerId, $startingCash);
            $this->db->commit();
        } catch (\PDOException $e) {
            $this->db->rollBack();
            if ($e->getCode() === '23000') {
                throw new GameError('err.duplicate');
            }
            throw $e;
        }
        return ['user_id' => $userId, 'player_id' => $playerId, 'residence_city' => $city];
    }

    /** ETS2 solo deja empezar en una ciudad con garaje. @throws GameError */
    public function checkResidence(string $city): void
    {
        $q = $this->db->prepare('SELECT has_garage FROM cities WHERE code = ?');
        $q->execute([$city]);
        $garage = $q->fetchColumn();
        if (!$garage) {
            throw new GameError($garage === false ? 'err.city_unknown' : 'err.city_no_garage');
        }
    }

    /** Lo que recibe un jugador al empezar, al registrarse o al reiniciar la cuenta. Va dentro de la transacción de quien llama. */
    public function grantStart(int $playerId, int $startingCash): void
    {
        $ledger = new Ledger($this->db);
        $this->db->prepare('INSERT INTO player_licenses (player_id, license_code) VALUES (?, ?)')->execute([$playerId, Licenses::START]);
        $cash = $ledger->account('player', $playerId, 'cash');
        if ($startingCash > 0) {
            $ledger->post('Fondos iniciales', [$ledger->account('system', null, 'grants') => -$startingCash, $cash => $startingCash], 'grant', $playerId, 0);
        }
    }

    /** El jugador con sus saldos: cash_cents, el personal, y company_cash_cents, el de su empresa (null si no tiene). */
    public function byUser(int $userId): ?array
    {
        $q = $this->db->prepare(
            "SELECT p.*, u.display_name, u.email, u.locale, u.avatar, u.game_profile_path, u.totp_enabled_at, u.email_verified_at,
                    (SELECT COALESCE(SUM(lp.amount_cents), 0) FROM ledger_accounts a JOIN ledger_postings lp ON lp.account_id = a.id
                     WHERE a.owner_type = 'player' AND a.owner_id = p.id AND a.kind = 'cash') AS cash_cents,
                    (SELECT COALESCE(SUM(lp.amount_cents), 0) FROM ledger_accounts a JOIN ledger_postings lp ON lp.account_id = a.id
                     WHERE a.owner_type = 'company' AND a.owner_id = co.id AND a.kind = 'cash') * (co.id > 0) AS company_cash_cents,
                    (SELECT j.id FROM jobs j WHERE j.assigned_player_id = p.id AND j.status IN ('assigned','in_progress') LIMIT 1) AS active_job_id
             FROM players p JOIN users u ON u.id = p.user_id LEFT JOIN companies co ON co.owner_player_id = p.id WHERE p.user_id = ? AND u.deleted_at IS NULL"
        );
        $q->execute([$userId]);
        return $q->fetch() ?: null;
    }

    /**
     * Guarda a mano los DLC de mapas del jugador. Solo mientras el tracker no los haya leído de su instalación.
     * @param list<string> $codes
     */
    public function setDlcs(int $playerId, array $codes): void
    {
        if ((new Dlcs($this->db))->syncedAt($playerId) !== null) {
            return;
        }
        $valid = $this->db->query('SELECT code FROM dlcs')->fetchAll(\PDO::FETCH_COLUMN);
        $codes = array_values(array_intersect($valid, $codes));
        unset($this->dlcs[$playerId]);
        $this->db->beginTransaction();
        try {
            $this->db->prepare('DELETE FROM player_dlcs WHERE player_id = ?')->execute([$playerId]);
            $ins = $this->db->prepare('INSERT INTO player_dlcs (player_id, dlc) VALUES (?, ?)');
            foreach ($codes as $c) {
                $ins->execute([$playerId, $c]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** @return list<string> */
    public function dlcs(int $playerId): array
    {
        $q = $this->db->prepare('SELECT dlc FROM player_dlcs WHERE player_id = ?');
        $q->execute([$playerId]);
        return $q->fetchAll(\PDO::FETCH_COLUMN);
    }

    /**
     * Mapa base siempre. Mientras no se sepa qué DLC tiene (ni leídos por el cliente ni marcados a mano), no se limita nada.
     */
    public function canUseDlc(int $playerId, ?string $dlc): bool
    {
        if ($dlc === null) {
            return true;
        }
        if (!isset($this->dlcs[$playerId])) {
            $codes = $this->dlcs($playerId);
            $this->dlcs[$playerId] = ['codes' => $codes, 'known' => $codes !== [] || (new Dlcs($this->db))->syncedAt($playerId) !== null];
        }
        return !$this->dlcs[$playerId]['known'] || in_array($dlc, $this->dlcs[$playerId]['codes'], true);
    }

    /** @return list<string> */
    public function licenses(int $playerId): array
    {
        $q = $this->db->prepare('SELECT license_code FROM player_licenses WHERE player_id = ?');
        $q->execute([$playerId]);
        return $q->fetchAll(\PDO::FETCH_COLUMN);
    }
}
