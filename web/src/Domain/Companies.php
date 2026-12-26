<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Empresas de los jugadores. La empresa cobra los portes que conduce su dueño, paga los gastos del negocio y reparte:
 * - a quien conduce, driver_share_pct del beneficio de cada porte (lo cobrado menos gasóleo y peajes), al entregarlo;
 * - al dueño, profit_share_pct del beneficio de cada mes de juego, al cerrarlo. Lo demás se queda en la empresa.
 */
final class Companies
{
    /** Gastos de constitución y lo mínimo que hay que poner de capital, que sigue siendo dinero de la empresa. */
    public const FEE_CENTS = 60000;
    public const MIN_CAPITAL_CENTS = 300000;
    /** Reparto con el que empieza: el conductor, lo mismo que un asalariado. */
    public const DRIVER_SHARE = 45;
    public const PROFIT_SHARE = 20;

    /** Movimientos que no son ingresos ni gastos del mes: dinero del dueño, inversiones y capital de préstamos. */
    private const NOT_RESULT = "'^(company_(transfer|dividend)|vehicle_(new|used|private|buyback|part)|garage_(buy|private|upgrade|buyback)|loan_|bank_savings|card_(payment|cash)|deposit_(open|close)|fund_(buy|sell)|restart)'";

    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger)
    {
    }

    /** Crea la empresa del jugador y pasa el capital de su cuenta personal a la de la empresa. @throws GameError */
    public function create(array $player, string $name, string $city, int $capitalCents, int $driverShare, int $profitShare): int
    {
        $id = (int) $player['id'];
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        $slug = self::slug($name);
        if (!preg_match('/^[\p{L}\p{N} &.,\'-]{3,60}$/u', $name) || strlen($slug) < 2) {
            throw new GameError('err.company_name');
        }
        self::checkShares($driverShare, $profitShare);
        if ($capitalCents < self::MIN_CAPITAL_CENTS) {
            throw new GameError('err.company_capital');
        }
        $q = $this->db->prepare('SELECT 1 FROM cities WHERE code = ?');
        $q->execute([$city]);
        if (!$q->fetchColumn()) {
            throw new GameError('err.city_unknown');
        }
        return $this->tx(function () use ($id, $name, $slug, $city, $capitalCents, $driverShare, $profitShare): int {
            $now = $this->lock($id);
            $wallets = new Wallets($this->db, $this->ledger);
            if ($wallets->company($id)) {
                throw new GameError('err.company_exists');
            }
            $cash = $wallets->get($id, 'personal')['account'];
            if ($this->ledger->balanceForUpdate($cash) < $capitalCents + self::FEE_CENTS) {
                throw new GameError('err.company_money');
            }
            try {
                $this->db->prepare('INSERT INTO companies (owner_player_id, name, slug, hq_city, driver_share_pct, profit_share_pct, founded_game_min, month_start_min)
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([$id, $name, $slug, $city, $driverShare, $profitShare, $now, $now]);
            } catch (\PDOException $e) {
                throw $e->getCode() === '23000' ? new GameError('err.company_taken') : $e;
            }
            $company = (int) $this->db->lastInsertId();
            $this->ledger->post($name, [$cash => -self::FEE_CENTS, $this->ledger->account('system', null, 'registry') => self::FEE_CENTS], 'company_setup', $company, $now);
            $wallets->transfer($id, 'personal', 'company', $capitalCents);
            $this->db->prepare("UPDATE players SET stage = 'company' WHERE id = ?")->execute([$id]);
            return $company;
        });
    }

    /** Cambia el reparto. Vale desde el próximo porte y para el mes en curso. @throws GameError */
    public function setShares(int $playerId, int $driverShare, int $profitShare): void
    {
        self::checkShares($driverShare, $profitShare);
        $company = (new Wallets($this->db, $this->ledger))->company($playerId) ?? throw new GameError('err.no_company');
        $this->db->prepare('UPDATE companies SET driver_share_pct = ?, profit_share_pct = ? WHERE id = ?')->execute([$driverShare, $profitShare, $company['id']]);
    }

    /** Lo que cobra quien conduce de un porte. Si el porte no da beneficio, nada. */
    public static function wage(int $payCents, int $expensesCents, int $sharePct): int
    {
        return intdiv(max(0, $payCents - $expensesCents) * $sharePct, 100);
    }

    /** Ingresos, gastos y beneficio de la empresa entre dos momentos de su reloj, sin contar el primero. @return array{in:int, out:int, result:int} */
    public function result(int $companyId, int $from, int $to): array
    {
        $q = $this->db->prepare(
            'SELECT COALESCE(SUM(GREATEST(p.amount_cents, 0)), 0) AS income, COALESCE(SUM(LEAST(p.amount_cents, 0)), 0) AS expenses
             FROM ledger_postings p JOIN ledger_transactions t ON t.id = p.transaction_id
             WHERE p.account_id IN (?, ?) AND t.game_time_min > ? AND t.game_time_min <= ? AND t.reference_type NOT REGEXP ' . self::NOT_RESULT
        );
        $q->execute([$this->ledger->account('company', $companyId, 'cash'), $this->ledger->account('company', $companyId, 'card'), $from, $to]);
        $r = $q->fetch();
        return ['in' => (int) $r['income'], 'out' => (int) $r['expenses'], 'result' => (int) $r['income'] + (int) $r['expenses']];
    }

    /** Últimos meses cerrados, el más reciente primero. */
    public function months(int $companyId, int $limit = 12): array
    {
        $q = $this->db->prepare('SELECT * FROM company_months WHERE company_id = ? ORDER BY ends_min DESC LIMIT ' . max(1, $limit));
        $q->execute([$companyId]);
        return $q->fetchAll();
    }

    /**
     * Cierra los meses que hayan vencido y paga al dueño su parte del beneficio, hasta donde llegue la cuenta. Con un porte en marcha
     * espera, porque cambiar el saldo del jugador recarga la partida. Se llama al abrir la web y con lo que manda el programa.
     *
     * @return ?int céntimos pagados; null si no había ningún mes que cerrar
     */
    public function closeMonths(int $playerId): ?int
    {
        $q = $this->db->prepare(
            "SELECT 1 FROM players p JOIN companies c ON c.owner_player_id = p.id AND c.month_start_min + ? <= p.game_time_min
             WHERE p.id = ? AND NOT EXISTS (SELECT 1 FROM jobs j WHERE j.assigned_player_id = p.id AND j.status = 'in_progress')"
        );
        $q->execute([Economy::MONTH_MIN, $playerId]);
        if (!$q->fetchColumn() || (new VehicleState($this->db))->driving($playerId)) {
            return null;
        }
        return $this->tx(function () use ($playerId): int {
            $now = $this->lock($playerId);
            $wallets = new Wallets($this->db, $this->ledger);
            $company = $wallets->company($playerId);
            $id = (int) $company['id'];
            $account = $wallets->get($playerId, 'company')['account'];
            $balance = $this->ledger->balanceForUpdate($account);
            $total = 0;
            for ($start = (int) $company['month_start_min']; $start + Economy::MONTH_MIN <= $now; $start = $end) {
                $end = $start + Economy::MONTH_MIN;
                $result = $this->result($id, $start, $end)['result'];
                $paid = max(0, min($balance, intdiv(max(0, $result) * (int) $company['profit_share_pct'], 100)));
                if ($paid > 0) {
                    $this->ledger->post($company['name'], [$account => -$paid, $wallets->get($playerId, 'personal')['account'] => $paid], 'company_dividend', $id, $now);
                    $balance -= $paid;
                    $total += $paid;
                }
                $this->db->prepare('INSERT INTO company_months (company_id, ends_min, result_cents, paid_cents) VALUES (?, ?, ?, ?)')->execute([$id, $end, $result, $paid]);
                $this->db->prepare('UPDATE companies SET month_start_min = ? WHERE id = ?')->execute([$end, $id]);
            }
            return $total;
        });
    }

    private static function checkShares(int ...$shares): void
    {
        if (min($shares) < 0 || max($shares) > 100) {
            throw new GameError('err.company_share');
        }
    }

    /** Nombre para la dirección web: «Transportes Peña» → transportes-pena. */
    public static function slug(string $name): string
    {
        // Con las entidades de HTML se quitan los acentos sin depender de la extensión intl: ñ → &ntilde; → n
        $plain = preg_replace('/&([a-z]{1,2})(?:acute|grave|circ|uml|tilde|cedil|ring|slash|caron|lig);/i', '$1', htmlentities($name, ENT_NOQUOTES | ENT_HTML5));
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(html_entity_decode((string) $plain))), '-');
    }

    /** Bloquea al jugador y devuelve su reloj. */
    private function lock(int $playerId): int
    {
        $q = $this->db->prepare('SELECT game_time_min FROM players WHERE id = ? FOR UPDATE');
        $q->execute([$playerId]);
        return (int) $q->fetchColumn();
    }

    private function tx(callable $fn): mixed
    {
        $own = !$this->db->inTransaction();
        if ($own) {
            $this->db->beginTransaction();
        }
        try {
            $r = $fn();
            if ($own) {
                $this->db->commit();
            }
            return $r;
        } catch (\Throwable $e) {
            if ($own) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
