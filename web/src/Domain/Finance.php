<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Resumen económico de uno o varios titulares: ingresos y gastos por categoría, evolución del dinero y movimientos.
 * Se suman todas sus cuentas a la vez, también las de deuda. Así lo que pasa de una a otra (ahorro, tarjeta, capital de un préstamo) se
 * anula solo y de una cuota únicamente cuenta como gasto lo que se queda el banco.
 */
final class Finance
{
    /** Categoría de cada tipo de apunte (ledger_transactions.reference_type). El signo dice si es ingreso o gasto. */
    public const CATEGORIES = [
        'jobs' => ['job', 'intro_job'],
        'salary' => ['company_wage'],
        'dividend' => ['company_dividend'],
        'fuel' => ['fuel'],
        'toll' => ['toll'],
        'fines' => ['fine'],
        'workshop' => ['vehicle_repair', 'vehicle_renew', 'vehicle_service'],
        'damage' => ['vehicle_damage', 'vehicle_damage_truck', 'vehicle_damage_trailer'],
        'vehicles' => ['vehicle_new', 'vehicle_used', 'vehicle_private', 'vehicle_buyback', 'loan_seizure'],
        'parts' => ['vehicle_part'],
        'garages' => ['garage_buy', 'garage_private', 'garage_upgrade', 'garage_buyback'],
        'rent' => ['vehicle_rent', 'garage_rent'],
        'insurance' => ['insurance_'],
        'travel' => ['trip', 'vehicle_tow'],
        'licenses' => ['license', 'license_exam', 'license_refund'],
        'interest' => ['bank_interest', 'deposit_interest', 'fund_gain'],
        'bank' => ['bank_', 'loan_', 'card_', 'deposit_', 'fund_'],
        'transfer' => ['company_transfer'],
        'setup' => ['company_setup'],
        'grant' => ['grant', 'restart'],
    ];
    public const PERIODS = ['month' => 1, 'quarter' => 3, 'year' => 12, 'all' => null];

    public function __construct(private readonly \PDO $db)
    {
    }

    public static function category(?string $type): string
    {
        $type = (string) $type;
        foreach (self::CATEGORIES as $category => $types) {
            foreach ($types as $t) {
                if ($t === $type || (str_ends_with($t, '_') && str_starts_with($type, $t))) {
                    return $category;
                }
            }
        }
        return 'other';
    }

    /** Condición SQL de las cuentas de estos titulares. @param list<array> $owners @return array{0:string, 1:list<int|string>} */
    private static function where(array $owners, array $kinds): array
    {
        $sql = $args = [];
        foreach ($owners as $o) {
            $sql[] = '(a.owner_type = ? AND a.owner_id = ?)';
            array_push($args, $o['owner_type'], $o['owner_id']);
        }
        return ['(' . implode(' OR ', $sql) . ") AND a.kind IN ('" . implode("','", $kinds) . "')", $args];
    }

    /**
     * Ingresos y gastos por categoría desde un minuto del reloj de juego, de mayor a menor.
     *
     * @return array{in:array<string, int>, out:array<string, int>, total_in:int, total_out:int} importes positivos
     */
    public function summary(array $owners, int $since): array
    {
        [$where, $args] = self::where($owners, Banking::KINDS);
        $q = $this->db->prepare(
            "SELECT type, SUM(IF(n > 0, n, 0)) AS plus, SUM(IF(n < 0, -n, 0)) AS minus FROM (
                SELECT t.id, t.reference_type AS type, SUM(p.amount_cents) AS n FROM ledger_accounts a JOIN ledger_postings p ON p.account_id = a.id
                JOIN ledger_transactions t ON t.id = p.transaction_id WHERE {$where} AND COALESCE(t.game_time_min, 0) >= ? GROUP BY t.id, t.reference_type) x GROUP BY type"
        );
        $q->execute([...$args, $since]);
        $in = $out = [];
        foreach ($q->fetchAll() as $r) {
            $c = self::category($r['type']);
            $in[$c] = ($in[$c] ?? 0) + (int) $r['plus'];
            $out[$c] = ($out[$c] ?? 0) + (int) $r['minus'];
        }
        $in = array_filter($in);
        $out = array_filter($out);
        arsort($in);
        arsort($out);
        return ['in' => $in, 'out' => $out, 'total_in' => array_sum($in), 'total_out' => array_sum($out)];
    }

    /**
     * Dinero (cuentas, ahorro e inversiones, sin restar deudas) al final de cada tramo, e ingresos y gastos de cada mes.
     * Los tramos son días durante el primer mes y medio de carrera y después meses.
     *
     * @return array{step:string, points:list<array{n:int, cents:int}>, months:list<array{n:int, in:int, out:int}>}
     */
    public function evolution(array $owners, int $now): array
    {
        $daily = $now < 45 * 1440;
        $step = $daily ? 1440 : Economy::MONTH_MIN;
        [$where, $args] = self::where($owners, ['cash', 'savings', 'deposit', 'fund']);
        $q = $this->db->prepare(
            "SELECT LEAST(COALESCE(t.game_time_min, 0), ?) DIV {$step} AS n, SUM(p.amount_cents) FROM ledger_accounts a JOIN ledger_postings p ON p.account_id = a.id
             JOIN ledger_transactions t ON t.id = p.transaction_id WHERE {$where} GROUP BY n"
        );
        $q->execute([$now, ...$args]);
        $moves = $q->fetchAll(\PDO::FETCH_KEY_PAIR);
        $points = [];
        $sum = 0;
        for ($n = 0; $n <= intdiv($now, $step); $n++) {
            $sum += (int) ($moves[$n] ?? 0);
            $points[] = ['n' => $n + 1, 'cents' => $sum];
        }

        $last = intdiv($now, Economy::MONTH_MIN);
        $first = max(0, $last - 11);
        [$where, $args] = self::where($owners, Banking::KINDS);
        $q = $this->db->prepare(
            'SELECT n, SUM(IF(c > 0, c, 0)) AS plus, SUM(IF(c < 0, -c, 0)) AS minus FROM (
                SELECT t.id, LEAST(COALESCE(t.game_time_min, 0), ?) DIV ' . Economy::MONTH_MIN . " AS n, SUM(p.amount_cents) AS c
                FROM ledger_accounts a JOIN ledger_postings p ON p.account_id = a.id JOIN ledger_transactions t ON t.id = p.transaction_id
                WHERE {$where} AND COALESCE(t.game_time_min, 0) >= ? GROUP BY t.id, n) x GROUP BY n"
        );
        $q->execute([$now, ...$args, $first * Economy::MONTH_MIN]);
        $flow = array_column($q->fetchAll(), null, 'n');
        $months = [];
        for ($n = $first; $n <= $last; $n++) {
            $months[] = ['n' => $n + 1, 'in' => (int) ($flow[$n]['plus'] ?? 0), 'out' => (int) ($flow[$n]['minus'] ?? 0)];
        }
        return ['step' => $daily ? 'day' : 'month', 'points' => array_slice($points, -45), 'months' => $months];
    }

    /** Valor de lo que poseen: camiones y remolques por lo que da el concesionario y garajes por lo que paga el sistema. */
    public function assets(array $owners): array
    {
        $out = ['vehicles' => 0, 'garages' => 0];
        foreach ($owners as $o) {
            $q = $this->db->prepare('SELECT * FROM vehicles WHERE owner_type = ? AND owner_id = ?');
            $q->execute([$o['owner_type'], $o['owner_id']]);
            foreach ($q->fetchAll() as $v) {
                $out['vehicles'] += VehicleMarket::dealerOffer((int) $v['new_value_cents'], (int) $v['odometer_km'], VehicleMarket::wear($v));
            }
            $q = $this->db->prepare('SELECT g.places, c.garage_price_cents FROM garages g JOIN cities c ON c.code = g.city_code WHERE g.'
                . ($o['owner_type'] === 'company' ? 'owner_company_id' : 'owner_player_id') . ' = ?');
            $q->execute([$o['owner_id']]);
            foreach ($q->fetchAll() as $g) {
                $out['garages'] += Garages::buyback((int) $g['garage_price_cents'], (int) $g['places']);
            }
        }
        return $out;
    }

    /** Movimientos de sus cuentas, del último al primero. $category limita a una categoría. */
    public function movements(array $owners, ?string $category, int $limit, int $offset = 0): array
    {
        [$where, $args] = self::where($owners, ['cash', 'savings', 'card']);
        if ($category !== null) {
            // Los tipos se sacan de los apuntes que hay: así vale también para los que terminan en «_» y para «other»
            $q = $this->db->prepare("SELECT DISTINCT t.reference_type FROM ledger_accounts a JOIN ledger_postings p ON p.account_id = a.id
                                     JOIN ledger_transactions t ON t.id = p.transaction_id WHERE {$where}");
            $q->execute($args);
            $types = array_filter($q->fetchAll(\PDO::FETCH_COLUMN), static fn (?string $t) => self::category($t) === $category);
            if (!$types) {
                return [];
            }
            $where .= ' AND COALESCE(t.reference_type, \'\') IN (' . implode(',', array_fill(0, count($types), '?')) . ')';
            array_push($args, ...array_map('strval', array_values($types)));
        }
        return Ledger::rows($this->db, $where, $args, $limit, $offset);
    }
}
