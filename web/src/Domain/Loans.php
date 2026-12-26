<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Banco: préstamos a interés fijo y con cuota constante (sistema francés), de un jugador o de su empresa. Son para comprar un vehículo
 * (purchase) o dinero libre con la garantía de un vehículo o un garaje que ya se tiene (pledge). Las condiciones las pone el banco del
 * titular (Banks); $o es siempre un titular de Banking::owner().
 * - La garantía queda con reserva de dominio: no se vende a otro jugador hasta pagar el préstamo.
 * - Los plazos corren con el reloj de juego. Las cuotas se cobran solas al ponerse al día (collect).
 * - Una cuota sin saldo paga comisión e intereses de demora. Con HOLD_AFTER el banco retiene la garantía, que no se puede usar, vender ni
 *   alquilar hasta ponerse al día. Con SEIZE_AFTER la embarga y
 *   lo que no cubra queda como deuda a plazos sin intereses.
 */
final class Loans
{
    /** Plazos en meses; los vehículos usados llegan a USED_MAX_MONTHS. */
    public const TERMS = [12, 24, 36, 48, 60, 72, 84];
    public const USED_MAX_MONTHS = 60;
    /** Entrada mínima, sobre el precio o la tasación (lo que sea menor). */
    public const DOWN_NEW = 0.20;
    public const DOWN_USED = 0.30;
    /** Con más kilómetros no sirve de garantía. */
    public const MAX_KM = 800000;
    public const MIN_PRINCIPAL_CENTS = 300000;
    /** Las cuotas de todos los préstamos no pueden pasar de esta parte de los ingresos netos. */
    public const MAX_DEBT_RATIO = 0.35;
    public const MIN_DELIVERIES = 10;
    /** Meses de los que se hace la media de ingresos. */
    public const INCOME_MONTHS = 3;
    /** Con menos de INCOME_MONTHS de carrera se cuenta al menos con el sueldo de un conductor novato. */
    public const NOVICE_INCOME_CENTS = 290000;
    public const OPENING_FEE = 0.01;
    /** Compensación por pagar antes de tiempo (la Ley 28/1998 permite hasta un 3 % a tipo fijo). */
    public const EARLY_FEE = 0.01;
    public const MIN_EARLY_CENTS = 50000;
    public const MISSED_FEE_CENTS = 3000;
    /** Puntos básicos que se suman al interés en las cuotas atrasadas. */
    public const LATE_EXTRA_BP = 200;
    /** Cuotas sin pagar con las que se embarga (la ley deja reclamar desde la segunda). */
    public const SEIZE_AFTER = 3;
    /** Cuotas sin pagar con las que se retiene la garantía. */
    public const HOLD_AFTER = 2;
    /** Plazos con la garantía de un garaje. */
    public const GARAGE_TERMS = [36, 60, 84, 120, 180];
    /** Interés más bajo que puede salir, en puntos básicos. */
    private const MIN_RATE = 300;
    /** Plazos para pagar la deuda que quede tras un embargo. */
    public const CLAIM_MONTHS = 12;
    /** Meses que un impago o un embargo pesan en el historial. */
    public const MEMORY_MONTHS = 12;
    /** Puntuación mínima => interés nominal anual (TIN) en puntos básicos. Por debajo de la última no hay préstamo. */
    public const RATES = [80 => 550, 65 => 695, 50 => 850, 35 => 995];

    /** Movimientos que no son gastos corrientes: inversiones, financiación y ajustes. */
    private const NOT_RUNNING = "'^(vehicle_(new|used|private|buyback|part|tow)|garage_(buy|private|upgrade|buyback)|loan_|bank_savings|card_(payment|cash)|deposit_|fund_|company_(setup|transfer|dividend)|license|grant|restart)'";

    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger)
    {
    }

    // ------------------------------------------------------------------ cálculo

    /** Cuota mensual constante, en céntimos. */
    public static function installment(int $principal, int $rateBp, int $months): int
    {
        $r = $rateBp / 120000;
        return (int) ceil($r > 0 ? $principal * $r / (1 - (1 + $r) ** -$months) : $principal / $months);
    }

    /**
     * Cuadro de amortización. La última cuota ajusta el redondeo.
     * @return list<array{principal:int, interest:int}>
     */
    public static function schedule(int $principal, int $rateBp, int $months, ?int $quota = null): array
    {
        $quota ??= self::installment($principal, $rateBp, $months);
        $rows = [];
        for ($left = $principal; $left > 0; $left -= $part) {
            $interest = self::interest($left, $rateBp, 1);
            $part = count($rows) === $months - 1 ? $left : min($left, max(1, $quota - $interest));
            $rows[] = ['principal' => $part, 'interest' => $interest];
        }
        return $rows;
    }

    /** TAE en tanto por uno: lo que cuesta de verdad el préstamo contando la comisión de apertura. */
    public static function apr(int $principal, int $fee, int $rateBp, int $months): float
    {
        $rows = self::schedule($principal, $rateBp, $months);
        $lo = 0.0;
        $hi = 0.1;
        for ($i = 0; $i < 50; $i++) {
            $mid = ($lo + $hi) / 2;
            $value = 0.0;
            foreach ($rows as $k => $row) {
                $value += ($row['principal'] + $row['interest']) / (1 + $mid) ** ($k + 1);
            }
            $value > $principal - $fee ? $lo = $mid : $hi = $mid;
        }
        return (1 + $lo) ** 12 - 1;
    }

    /** Puntos de solvencia, de 0 a 100, con lo que aporta cada cosa. */
    public static function score(array $history, float $extraDown): array
    {
        $parts = [
            'base' => 40,
            'deliveries' => (int) min(20, intdiv($history['deliveries'], 2)),
            'reputation' => max(-20, min(20, $history['reputation'])),
            'on_time' => (int) min(15, $history['on_time']),
            'down' => (int) min(10, max(0, floor($extraDown * 50))),
            'missed' => -10 * $history['missed'],
        ];
        return ['parts' => $parts, 'total' => max(0, min(100, array_sum($parts)))];
    }

    /** Interés que corresponde a una puntuación; null si no llega al mínimo. */
    public static function rate(int $score): ?int
    {
        foreach (self::RATES as $min => $bp) {
            if ($score >= $min) {
                return $bp;
            }
        }
        return null;
    }

    /** Interés de un banco, a partir del que da la puntuación. */
    public static function bankRate(int $rateBp, ?array $terms): int
    {
        return $terms === null ? $rateBp : max(self::MIN_RATE, $rateBp + $terms['loan']);
    }

    private static function interest(int $cents, int $rateBp, float $months): int
    {
        return (int) round($cents * $rateBp / 120000 * $months);
    }

    // ------------------------------------------------------------------ solicitud

    /** Ingresos y comportamiento con el banco de un jugador o, con $o, de otro de sus titulares (su empresa). */
    public function history(array $player, ?array $o = null): array
    {
        $o ??= (new Banking($this->db, $this->ledger))->owner($player, 'personal');
        $now = $o['now'];
        $q = $this->db->prepare(
            "SELECT COALESCE(SUM(p.amount_cents), 0) FROM ledger_postings p JOIN ledger_transactions t ON t.id = p.transaction_id
             WHERE p.account_id IN (?, ?) AND t.game_time_min > ?
               AND ((p.amount_cents > 0 AND t.reference_type IN ('job', 'vehicle_rent', 'garage_rent', 'insurance_payout', 'insurance_refund', 'company_wage', 'company_dividend'))
                 OR (p.amount_cents < 0 AND t.reference_type NOT REGEXP " . self::NOT_RUNNING . '))'
        );
        $q->execute([$o['account'], $this->ledger->account($o['owner_type'], $o['owner_id'], 'card'), $now - self::INCOME_MONTHS * Economy::MONTH_MIN]);
        $months = $now / Economy::MONTH_MIN;
        $income = (int) round((int) $q->fetchColumn() / max(1, min(self::INCOME_MONTHS, $months)));
        $novice = $months < self::INCOME_MONTHS;

        $owner = [$o['owner_type'], $o['owner_id']];
        $since = max(0, $now - self::MEMORY_MONTHS * Economy::MONTH_MIN);
        $q = $this->db->prepare(
            "SELECT COALESCE(SUM(i.paid_game_min IS NOT NULL AND i.missed = 0), 0) AS on_time,
                    COALESCE(SUM(i.missed = 1 AND i.due_game_min >= ?), 0) AS missed,
                    COALESCE(SUM(i.missed = 1 AND i.paid_game_min IS NULL), 0) + COALESCE((SELECT c.missed FROM bank_cards c WHERE c.owner_type = ? AND c.owner_id = ?), 0) AS overdue
             FROM loan_installments i JOIN loans l ON l.id = i.loan_id WHERE l.owner_type = ? AND l.owner_id = ?"
        );
        $q->execute([$since, ...$owner, ...$owner]);
        $h = array_map('intval', $q->fetch());
        $q = $this->db->prepare("SELECT COUNT(*) FROM loans WHERE owner_type = ? AND owner_id = ? AND (status = 'claim' OR seized_game_min >= ?)");
        $q->execute([...$owner, $since]);
        return $h + [
            'seized' => (int) $q->fetchColumn(), 'deliveries' => $o['deliveries'], 'reputation' => $o['reputation'],
            'income' => $novice ? max($income, self::NOVICE_INCOME_CENTS) : max(0, $income), 'novice' => $novice && $income < self::NOVICE_INCOME_CENTS,
            'installments' => $this->monthly($o), 'cash' => $this->ledger->balance($o['account']),
            'debt' => -$this->ledger->balance($this->debtAccount($o)),
        ];
    }

    /** Lo que paga ahora al mes entre todos sus préstamos. */
    private function monthly(array $o): int
    {
        $q = $this->db->prepare(
            "SELECT COALESCE(SUM(i.principal_cents + i.interest_cents), 0) FROM loan_installments i
             JOIN (SELECT x.loan_id, MIN(x.n) AS n FROM loan_installments x JOIN loans l ON l.id = x.loan_id
                   WHERE l.owner_type = ? AND l.owner_id = ? AND x.paid_game_min IS NULL GROUP BY x.loan_id) f ON f.loan_id = i.loan_id AND f.n = i.n"
        );
        $q->execute([$o['owner_type'], $o['owner_id']]);
        return (int) $q->fetchColumn();
    }

    /** Lo que se quiere comprar: configuración nueva ('config') o anuncio ('listing'). @throws GameError */
    public function asset(string $type, int $id): array
    {
        if ($type === 'config') {
            $catalog = new VehicleCatalog($this->db);
            $c = $catalog->config($id) ?? throw new GameError('err.vehicle_unknown');
            $m = $catalog->model($c['model_code']) ?? throw new GameError('err.vehicle_unknown');
            if (!$m['sold_new']) {
                throw new GameError('err.vehicle_not_new');
            }
            return ['type' => $type, 'id' => $id, 'used' => false, 'km' => 0, 'price' => (int) $c['price_cents'], 'value' => (int) $c['price_cents'],
                'name' => $m['name'] . ' · ' . $c['name'], 'name_en' => $m['name_en'] . ' · ' . $c['name_en']];
        }
        $q = $this->db->prepare(
            "SELECT l.price_cents, ve.*, m.name AS model_name, m.name_en AS model_name_en FROM vehicle_listings l JOIN vehicles ve ON ve.id = l.vehicle_id
             LEFT JOIN vehicle_models m ON m.code = ve.model_code WHERE l.id = ? AND l.status = 'active' AND l.price_cents IS NOT NULL"
        );
        $q->execute([$id]);
        $v = $q->fetch() ?: throw new GameError('err.listing_gone');
        return ['type' => $type, 'id' => $id, 'used' => true, 'km' => (int) $v['odometer_km'], 'price' => (int) $v['price_cents'],
            'value' => VehicleMarket::dealerPrice((int) $v['new_value_cents'], (int) $v['odometer_km'], VehicleMarket::wear($v)),
            'name' => ($v['model_name'] ?? $v['model']) . ' (' . $v['plate'] . ')', 'name_en' => ($v['model_name_en'] ?? $v['model']) . ' (' . $v['plate'] . ')'];
    }

    /**
     * Lo que el titular puede poner como garantía: lo suyo que no esté alquilado, anunciado ni financiado. El precio y el valor son lo que
     * daría hoy por ello el concesionario o el sistema.
     *
     * @return array<string, array> por clave 'vehicle-ID' o 'garage-ID'
     */
    public function collateral(array $o): array
    {
        $out = [];
        $q = $this->db->prepare(
            "SELECT ve.*, m.name AS model_name, m.name_en AS model_name_en FROM vehicles ve LEFT JOIN vehicle_models m ON m.code = ve.model_code
             WHERE ve.owner_type = ? AND ve.owner_id = ? AND ve.renter_player_id IS NULL
               AND NOT EXISTS (SELECT 1 FROM vehicle_listings x WHERE x.vehicle_id = ve.id AND x.status = 'active')
               AND NOT EXISTS (SELECT 1 FROM loans l WHERE l.vehicle_id = ve.id AND l.status = 'active') ORDER BY ve.kind, ve.id"
        );
        $q->execute([$o['owner_type'], $o['owner_id']]);
        foreach ($q->fetchAll() as $v) {
            $value = VehicleMarket::dealerOffer((int) $v['new_value_cents'], (int) $v['odometer_km'], VehicleMarket::wear($v));
            $out['vehicle-' . $v['id']] = ['type' => 'vehicle', 'kind' => $v['kind'], 'id' => (int) $v['id'], 'used' => true, 'km' => (int) $v['odometer_km'], 'price' => $value, 'value' => $value,
                'name' => ($v['model_name'] ?? $v['model']) . ' (' . $v['plate'] . ')', 'name_en' => ($v['model_name_en'] ?? $v['model']) . ' (' . $v['plate'] . ')'];
        }
        $q = $this->db->prepare('SELECT g.*, c.name, c.name_en, c.garage_price_cents FROM garages g JOIN cities c ON c.code = g.city_code WHERE g.'
            . ($o['owner_type'] === 'company' ? 'owner_company_id' : 'owner_player_id') . " = ? AND g.renter_player_id IS NULL
               AND NOT EXISTS (SELECT 1 FROM garage_listings x WHERE x.garage_id = g.id)
               AND NOT EXISTS (SELECT 1 FROM loans l WHERE l.garage_id = g.id AND l.status = 'active') ORDER BY c.name");
        $q->execute([$o['owner_id']]);
        foreach ($q->fetchAll() as $g) {
            $value = Garages::buyback((int) $g['garage_price_cents'], (int) $g['places']);
            $out['garage-' . $g['id']] = ['type' => 'garage', 'kind' => 'garage', 'id' => (int) $g['id'], 'used' => true, 'km' => 0, 'price' => $value, 'value' => $value,
                'name' => 'Garaje de ' . $g['name'], 'name_en' => $g['name_en'] . ' garage'];
        }
        return $out;
    }

    /** @return list<int> plazos posibles, los más cortos primero. $terms: condiciones del banco */
    public static function terms(bool $used, ?array $terms = null, bool $garage = false): array
    {
        if ($garage) {
            return self::GARAGE_TERMS;
        }
        return array_values(array_filter(self::TERMS, static fn (int $t) => (!$used || $t <= self::USED_MAX_MONTHS) && $t <= ($terms['max_months'] ?? $t)));
    }

    /** Entrada mínima en tanto por uno. */
    public static function downRate(bool $used, ?array $terms = null): float
    {
        return ($used ? self::DOWN_USED : self::DOWN_NEW) + ($terms['down'] ?? 0.0);
    }

    /** Entrada mínima en céntimos. Lo que un particular pida por encima de la tasación lo pone el comprador. */
    public static function minDown(array $asset, ?array $terms = null): int
    {
        return $asset['price'] - (int) floor(min($asset['price'], $asset['value']) * (1 - self::downRate($asset['used'], $terms)));
    }

    /**
     * Estudio de la operación con las condiciones de un banco (null: las generales). 'reasons' son los motivos de denegación (vacío = aprobado).
     * En un préstamo con garantía (vehicle o garage) $down es la parte de su valor que no se presta.
     * @throws GameError si el plazo no existe
     */
    public static function study(array $asset, array $history, int $down, int $months, ?array $terms = null): array
    {
        $pledge = in_array($asset['type'], ['vehicle', 'garage'], true);
        if (!in_array($months, self::terms($asset['used'], $terms, $asset['type'] === 'garage'), true)) {
            throw new GameError('err.loan_term');
        }
        $min = self::minDown($asset, $terms);
        $down = max(0, min($asset['price'], $down));
        $principal = $asset['price'] - $down;
        // Los puntos por entrada se miden igual en todos los bancos: si no, el que pide más entrada saldría siempre más caro
        $score = self::score($history, ($down - self::minDown($asset)) / max(1, $asset['price']));
        $rate = self::rate($score['total']);
        // Sin interés asignado se enseña la cuota con el más alto
        $bp = self::bankRate($rate ?? max(self::RATES), $terms);
        $fee = (int) round($principal * ($terms['opening'] ?? self::OPENING_FEE));
        $quota = $principal > 0 ? self::installment($principal, $bp, $months) : 0;
        $ratio = $history['income'] > 0 ? ($history['installments'] + $quota) / $history['income'] : 1.0;
        $deliveries = $terms['deliveries'] ?? self::MIN_DELIVERIES;
        $reasons = array_keys(array_filter([
            'seized' => $history['seized'] > 0,
            'overdue' => $history['overdue'] > 0,
            'deliveries' => $history['deliveries'] < $deliveries,
            'km' => $asset['km'] > self::MAX_KM,
            $pledge ? 'ltv' : 'down' => $down < $min,
            'min' => $principal < self::MIN_PRINCIPAL_CENTS,
            'debt' => $terms !== null && $history['debt'] + $principal > $terms['debt'],
            'ratio' => $ratio > self::MAX_DEBT_RATIO,
            'score' => $rate === null,
            'cash' => !$pledge && $history['cash'] < $down + $fee,
        ]));
        return [
            'months' => $months, 'down' => $down, 'min_down' => $min, 'principal' => $principal, 'max' => $asset['price'] - $min, 'fee' => $fee, 'rate' => $bp, 'quota' => $quota,
            'interest' => $principal > 0 ? array_sum(array_column(self::schedule($principal, $bp, $months), 'interest')) : 0,
            'apr' => $principal > 0 ? self::apr($principal, $fee, $bp, $months) : 0.0,
            'ratio' => $ratio, 'score' => $score, 'deliveries' => $deliveries, 'debt' => $terms['debt'] ?? null, 'reasons' => $reasons,
        ];
    }

    /** Estudio en todos los plazos. @return array<int, array> */
    public static function studies(array $asset, array $history, int $down, ?array $terms): array
    {
        $out = [];
        foreach (self::terms($asset['used'], $terms, $asset['type'] === 'garage') as $months) {
            $out[$months] = self::study($asset, $history, $down, $months, $terms);
        }
        return $out;
    }

    /**
     * Firma el préstamo y compra el vehículo con él, todo o nada. Devuelve el id del préstamo.
     * $delivery: cómo se recoge el vehículo, tal como lo pide VehicleMarket.
     */
    public function buy(array $player, string $type, int $id, int $down, int $months, string $delivery = 'pickup'): int
    {
        return $this->tx(function () use ($player, $type, $id, $down, $months, $delivery) {
            $o = (new Banking($this->db, $this->ledger))->owner($player, 'personal');
            $this->ledger->balanceForUpdate($o['account']);
            $asset = $this->asset($type, $id);
            $loan = $this->sign($player, $o, $asset, $down, $months, 'purchase');
            $market = new VehicleMarket($this->db, $this->ledger);
            $vehicle = $type === 'config' ? $market->buyNew($player, $id, $delivery) : $market->buyListing($player, $id, $delivery);
            $v = $market->vehicle($vehicle);
            if ((int) $v['purchase_price_cents'] !== $asset['price']) {
                throw new GameError('err.loan_price'); // el vendedor lo cambió mientras se firmaba
            }
            $this->db->prepare('UPDATE loans SET vehicle_id = ?, vehicle_name = ? WHERE id = ?')
                ->execute([$vehicle, $v['model'] . ' (' . $v['plate'] . ')', $loan]);
            return $loan;
        });
    }

    /** Préstamo de dinero libre con la garantía de algo que ya tiene ($key de collateral()). Devuelve su id. @throws GameError */
    public function pledge(array $player, array $o, string $key, int $amount, int $months): int
    {
        return $this->tx(function () use ($player, $o, $key, $amount, $months) {
            // Las ventas de vehículos y garajes también empiezan bloqueando al jugador o la caja: nadie se lleva la garantía a la vez
            $this->db->prepare('SELECT id FROM players WHERE id = ? FOR UPDATE')->execute([$player['id']]);
            $this->ledger->balanceForUpdate($o['account']);
            if (preg_match('/^(vehicle|garage)-(\d{1,18})$/', $key, $m)) {
                $this->db->prepare("SELECT id FROM {$m[1]}s WHERE id = ? FOR UPDATE")->execute([$m[2]]);
            }
            $asset = $this->collateral($o)[$key] ?? throw new GameError('err.loan_collateral');
            $loan = $this->sign($player, $o, $asset, $asset['price'] - $amount, $months, 'pledge');
            $this->db->prepare("UPDATE loans SET {$asset['type']}_id = ? WHERE id = ?")->execute([$asset['id'], $loan]);
            return $loan;
        });
    }

    /** Aprueba la operación, abona el dinero y apunta las cuotas. */
    private function sign(array $player, array $o, array $asset, int $down, int $months, string $purpose): int
    {
        $terms = (new Banking($this->db, $this->ledger))->terms($o) ?? throw new GameError('err.bank_needed');
        $s = self::study($asset, $this->history($player, $o), $down, $months, $terms);
        if ($s['reasons'] || $asset['price'] - $down > $s['max']) {
            throw new GameError('err.loan_denied');
        }
        $this->db->prepare(
            'INSERT INTO loans (player_id, owner_type, owner_id, bank_code, purpose, vehicle_name, price_cents, principal_cents, fee_cents, rate_bp, early_bp, months, started_game_min)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$player['id'], $o['owner_type'], $o['owner_id'], $terms['code'], $purpose, mb_substr($asset['name'], 0, 120), $asset['price'], $s['principal'], $s['fee'], $s['rate'],
            (int) round($terms['early'] * 10000), $months, $o['now']]);
        $loan = (int) $this->db->lastInsertId();
        $this->ledger->post($asset['name'], [$o['account'] => $s['principal'], $this->debtAccount($o) => -$s['principal']], 'loan_grant', $loan, $o['now']);
        $this->ledger->post($asset['name'], [$o['account'] => -$s['fee'], $this->bankAccount() => $s['fee']], 'loan_fee', $loan, $o['now']);
        $this->addInstallments($loan, self::schedule($s['principal'], $s['rate'], $months), 1, $o['now']);
        return $loan;
    }

    // ------------------------------------------------------------------ consultas

    /** Préstamos del jugador y de su empresa con lo que falta por pagar y la próxima cuota. */
    public function all(int $playerId): array
    {
        $q = $this->db->prepare(self::SELECT . ' WHERE l.player_id = ? GROUP BY l.id ORDER BY l.status = \'paid\', l.id DESC');
        $q->execute([$playerId]);
        return $q->fetchAll();
    }

    public function find(int $playerId, int $id): ?array
    {
        $q = $this->db->prepare(self::SELECT . ' WHERE l.player_id = ? AND l.id = ? GROUP BY l.id');
        $q->execute([$playerId, $id]);
        return $q->fetch() ?: null;
    }

    private const SELECT = 'SELECT l.*, COALESCE(SUM(IF(i.paid_game_min IS NULL, i.principal_cents, 0)), 0) AS left_cents,
            COALESCE(SUM(i.paid_game_min IS NULL), 0) AS left_n, COALESCE(SUM(i.paid_game_min IS NOT NULL), 0) AS paid_n,
            COALESCE(SUM(i.paid_game_min IS NULL AND i.missed = 1), 0) AS overdue_n,
            MIN(IF(i.paid_game_min IS NULL AND i.missed = 0, i.due_game_min, NULL)) AS next_due,
            COALESCE(SUBSTRING_INDEX(GROUP_CONCAT(IF(i.paid_game_min IS NULL, i.principal_cents + i.interest_cents, NULL) ORDER BY i.n), \',\', 1), 0) AS quota_cents
         FROM loans l LEFT JOIN loan_installments i ON i.loan_id = l.id';

    public function installments(int $loanId): array
    {
        $q = $this->db->prepare('SELECT * FROM loan_installments WHERE loan_id = ? ORDER BY n');
        $q->execute([$loanId]);
        return $q->fetchAll();
    }

    /** Préstamo vivo que tiene el vehículo como garantía. */
    public function onVehicle(int $vehicleId): ?array
    {
        $q = $this->db->prepare("SELECT * FROM loans WHERE vehicle_id = ? AND status = 'active'");
        $q->execute([$vehicleId]);
        return $q->fetch() ?: null;
    }

    /** Préstamo vivo que tiene el garaje como garantía. */
    public function onGarage(int $garageId): ?array
    {
        $q = $this->db->prepare("SELECT * FROM loans WHERE garage_id = ? AND status = 'active'");
        $q->execute([$garageId]);
        return $q->fetch() ?: null;
    }

    /** Lo que cuesta hoy cancelar el préstamo entero, desglosado. */
    public function payoff(array $loan, int $now): array
    {
        $rows = array_filter($this->installments((int) $loan['id']), static fn (array $i) => $i['paid_game_min'] === null);
        $out = ['principal' => 0, 'interest' => 0, 'late' => 0, 'fee' => 0];
        $ahead = 0;
        foreach ($rows as $i) {
            $out['principal'] += (int) $i['principal_cents'];
            if ((int) $i['due_game_min'] <= $now) {
                $out['interest'] += (int) $i['interest_cents'];
                $out['late'] += $this->late($loan, $i, $now);
            } else {
                $ahead += (int) $i['principal_cents'];
            }
        }
        $early = $this->early($loan, $ahead, $now);
        $out['interest'] += $early['interest'];
        $out['fee'] = $early['fee'];
        return $out + ['total' => array_sum($out)];
    }

    /** Intereses desde la última cuota y compensación al adelantar capital. Tras un embargo no hay ni unos ni otra. */
    private function early(array $loan, int $capital, int $now): array
    {
        if ($loan['status'] !== 'active') {
            return ['interest' => 0, 'fee' => 0];
        }
        $elapsed = (max(0, $now - (int) $loan['started_game_min']) % Economy::MONTH_MIN) / Economy::MONTH_MIN;
        return ['interest' => self::interest($capital, (int) $loan['rate_bp'], $elapsed), 'fee' => (int) round($capital * (int) $loan['early_bp'] / 10000)];
    }

    /** Comisión e intereses de demora de una cuota. */
    private function late(array $loan, array $row, int $now): int
    {
        if (!$row['missed'] || $loan['status'] !== 'active') {
            return 0;
        }
        return self::MISSED_FEE_CENTS + self::interest((int) $row['principal_cents'] + (int) $row['interest_cents'],
            (int) $loan['rate_bp'] + self::LATE_EXTRA_BP, max(0, $now - (int) $row['due_game_min']) / Economy::MONTH_MIN);
    }

    // ------------------------------------------------------------------ cobros

    /**
     * Cobra las cuotas vencidas según el reloj de juego y embarga si toca. Se llama cuando avanza el reloj y al entrar en la web.
     * Con un porte en marcha espera a la entrega: cambiar el saldo obligaría a recargar la partida.
     * @return array{paid:int, missed:int, held:int, seized:int} lo que ha pasado en esta llamada
     */
    public function collect(int $playerId): array
    {
        $done = ['paid' => 0, 'missed' => 0, 'held' => 0, 'seized' => 0];
        $q = $this->db->prepare(
            "SELECT 1 FROM players p JOIN loans l ON l.player_id = p.id AND l.status <> 'paid'
             JOIN loan_installments i ON i.loan_id = l.id AND i.paid_game_min IS NULL AND i.due_game_min <= p.game_time_min
             WHERE p.id = ? AND NOT EXISTS (SELECT 1 FROM jobs j WHERE j.assigned_player_id = p.id AND j.status = 'in_progress') LIMIT 1"
        );
        $q->execute([$playerId]);
        if (!$q->fetchColumn() || (new VehicleState($this->db))->driving($playerId)) {
            return $done;
        }
        return $this->tx(function () use ($playerId, $done) {
            $balances = [];
            $q = $this->db->prepare('SELECT game_time_min FROM players WHERE id = ?');
            $q->execute([$playerId]);
            $now = (int) $q->fetchColumn();
            $loans = $this->db->prepare("SELECT * FROM loans WHERE player_id = ? AND status <> 'paid' ORDER BY id FOR UPDATE");
            $loans->execute([$playerId]);
            foreach ($loans->fetchAll() as $loan) {
                $cash = $this->cashAccount($loan);
                $balance = $balances[$cash] ??= $this->ledger->balanceForUpdate($cash);
                $unpaid = 0;
                foreach ($this->installments((int) $loan['id']) as $i) {
                    if ($i['paid_game_min'] !== null || (int) $i['due_game_min'] > $now) {
                        continue;
                    }
                    $late = $this->late($loan, $i, $now);
                    $due = (int) $i['principal_cents'] + (int) $i['interest_cents'] + $late;
                    // Primero la más antigua: mientras falte una no se cobran las siguientes
                    if ($unpaid === 0 && $balance >= $due) {
                        $this->payInstallment($loan, $i, $late, $cash, $now);
                        $balance -= $due;
                        $done['paid']++;
                        continue;
                    }
                    $unpaid++;
                    if (!$i['missed']) {
                        $this->db->prepare('UPDATE loan_installments SET missed = 1 WHERE loan_id = ? AND n = ?')->execute([$loan['id'], $i['n']]);
                        $done['missed']++;
                    }
                }
                if ($unpaid >= self::SEIZE_AFTER && $loan['status'] === 'active') {
                    $balance += $this->seize($loan, $cash, $now);
                    $done['seized']++;
                } elseif ($unpaid === 0) {
                    $this->closeIfPaid((int) $loan['id'], $now);
                    if ($loan['held_game_min'] !== null) {
                        $this->db->prepare('UPDATE loans SET held_game_min = NULL WHERE id = ?')->execute([$loan['id']]);
                    }
                } elseif ($unpaid >= self::HOLD_AFTER && $loan['status'] === 'active' && $loan['held_game_min'] === null && $loan['bank_code'] !== null) {
                    // Los préstamos de antes de los bancos no tenían esta condición
                    $this->hold($loan, $now);
                    $done['held']++;
                }
                $balances[$cash] = $balance;
            }
            return $done;
        });
    }

    /** Retiene la garantía hasta que se ponga al día. Si la tiene alquilada otro jugador, sigue con ella: no es quien debe. */
    private function hold(array $loan, int $now): void
    {
        $this->db->prepare('UPDATE loans SET held_game_min = ? WHERE id = ?')->execute([$now, $loan['id']]);
        if ($loan['vehicle_id'] !== null) {
            $q = $this->db->prepare('SELECT renter_player_id FROM vehicles WHERE id = ?');
            $q->execute([$loan['vehicle_id']]);
            if ($q->fetchColumn() === null) {
                $this->db->prepare("UPDATE vehicle_listings SET status = 'withdrawn', closed_at = NOW() WHERE vehicle_id = ? AND status = 'active'")->execute([$loan['vehicle_id']]);
                (new VehicleState($this->db))->release((int) $loan['vehicle_id']);
            }
        }
        if ($loan['garage_id'] !== null) {
            $this->db->prepare('DELETE FROM garage_listings WHERE garage_id = ?')->execute([$loan['garage_id']]);
        }
    }

    private function payInstallment(array $loan, array $row, int $late, int $cash, int $now): void
    {
        $principal = (int) $row['principal_cents'];
        $cost = (int) $row['interest_cents'] + $late;
        $this->ledger->post($row['n'] . ' · ' . $loan['vehicle_name'], [$cash => -$principal - $cost,
            $this->debtAccount($loan) => $principal, $this->bankAccount() => $cost], 'loan_payment', (int) $loan['id'], $now);
        $this->db->prepare('UPDATE loan_installments SET paid_game_min = ?, late_cents = ? WHERE loan_id = ? AND n = ?')
            ->execute([$now, $late, $loan['id'], $row['n']]);
    }

    /** Embargo: el concesionario se queda el vehículo, o el sistema el garaje, por su tasación y se resta de la deuda. Devuelve lo que sobra para el jugador. */
    private function seize(array $loan, int $cash, int $now): int
    {
        $id = (int) $loan['id'];
        $rows = array_filter($this->installments($id), static fn (array $i) => $i['paid_game_min'] === null);
        $principal = array_sum(array_column($rows, 'principal_cents'));
        $cost = 0;
        foreach ($rows as $i) {
            if ((int) $i['due_game_min'] <= $now) {
                $cost += (int) $i['interest_cents'] + $this->late($loan, $i, $now);
            }
        }
        $garage = $loan['garage_id'] !== null;
        $value = $garage ? (new Garages($this->db, $this->ledger))->repossess((int) $loan['garage_id'])
            : (new VehicleMarket($this->db, $this->ledger))->repossess((int) $loan['vehicle_id'], (int) $loan['player_id']);
        $debt = $principal + $cost;
        $covered = min($debt, $value);
        $left = $debt - $covered;
        $this->ledger->post($loan['vehicle_name'], [$this->ledger->account('system', null, $garage ? 'real_estate' : 'vehicle_dealer') => -$value, $cash => $value - $covered,
            $this->debtAccount($loan) => $covered - $cost, $this->bankAccount() => $cost], 'loan_seizure', $id, $now);
        // Las cuotas atrasadas se quedan en el historial como incumplidas; la deuda que falte pasa a plazos nuevos
        $this->db->prepare('DELETE FROM loan_installments WHERE loan_id = ? AND paid_game_min IS NULL AND missed = 0')->execute([$id]);
        $this->db->prepare('UPDATE loan_installments SET paid_game_min = ? WHERE loan_id = ? AND paid_game_min IS NULL')->execute([$now, $id]);
        $this->db->prepare("UPDATE loans SET status = ?, seized_game_min = ?, seized_cents = ?, closed_game_min = ? WHERE id = ?")
            ->execute([$left > 0 ? 'claim' : 'paid', $now, $value, $left > 0 ? null : $now, $id]);
        if ($left > 0) {
            $this->addInstallments($id, self::schedule($left, 0, self::CLAIM_MONTHS), $this->nextNumber($id), $now);
        }
        return $value - $covered;
    }

    // ------------------------------------------------------------------ pagos anticipados

    /** Cancela el préstamo entero. */
    public function cancel(array $player, int $loanId): void
    {
        $this->tx(function () use ($player, $loanId) {
            $loan = $this->own($player, $loanId);
            $cash = $this->cashAccount($loan);
            $balance = $this->ledger->balanceForUpdate($cash);
            if ($balance < $this->payoff($loan, (int) $player['game_time_min'])['total']) {
                throw new GameError('err.no_money');
            }
            $this->settle($loan, $cash, (int) $player['game_time_min']);
        });
    }

    /** Paga todo lo que falta desde la caja, sin mirar el saldo. Va dentro de la transacción de quien llama. */
    public function settle(array $loan, int $cash, int $now): void
    {
        $p = $this->payoff($loan, $now);
        $cost = $p['total'] - $p['principal'];
        $this->ledger->post($loan['vehicle_name'], [$cash => -$p['total'], $this->debtAccount($loan) => $p['principal'],
            $this->bankAccount() => $cost], 'loan_cancel', (int) $loan['id'], $now);
        // Lo que no había vencido se borra: no cuenta como cuota pagada a tiempo
        $this->db->prepare('DELETE FROM loan_installments WHERE loan_id = ? AND paid_game_min IS NULL AND due_game_min > ?')->execute([$loan['id'], $now]);
        $this->db->prepare('UPDATE loan_installments SET paid_game_min = ? WHERE loan_id = ? AND paid_game_min IS NULL')->execute([$now, $loan['id']]);
        $this->closeIfPaid((int) $loan['id'], $now);
    }

    /** Adelanta parte del capital. $keepQuota: se mantiene la cuota y se acaba antes; si no, baja la cuota. */
    public function amortize(array $player, int $loanId, int $amount, bool $keepQuota): void
    {
        $this->tx(function () use ($player, $loanId, $amount, $keepQuota) {
            $now = (int) $player['game_time_min'];
            $loan = $this->own($player, $loanId);
            $cash = $this->cashAccount($loan);
            $balance = $this->ledger->balanceForUpdate($cash);
            if ($loan['status'] !== 'active') {
                throw new GameError('err.loan_claim');
            }
            $rows = array_values(array_filter($this->installments($loanId), static fn (array $i) => $i['paid_game_min'] === null));
            if ((int) $rows[0]['due_game_min'] <= $now) {
                throw new GameError('err.loan_overdue');
            }
            $left = array_sum(array_column($rows, 'principal_cents'));
            if ($amount < self::MIN_EARLY_CENTS || $amount >= $left) {
                throw new GameError('err.loan_amount');
            }
            $cost = array_sum($this->early($loan, $amount, $now));
            if ($balance < $amount + $cost) {
                throw new GameError('err.no_money');
            }
            $this->ledger->post($loan['vehicle_name'], [$cash => -$amount - $cost, $this->debtAccount($loan) => $amount,
                $this->bankAccount() => $cost], 'loan_early', $loanId, $now);
            $this->db->prepare('DELETE FROM loan_installments WHERE loan_id = ? AND paid_game_min IS NULL')->execute([$loanId]);
            $quota = $keepQuota ? (int) $rows[0]['principal_cents'] + (int) $rows[0]['interest_cents'] : null;
            $this->addInstallments($loanId, self::schedule($left - $amount, (int) $loan['rate_bp'], count($rows), $quota), (int) $rows[0]['n'],
                (int) $rows[0]['due_game_min'] - Economy::MONTH_MIN);
        });
    }

    // ------------------------------------------------------------------ internos

    /** @param int $from la primera cuota vence un mes después */
    private function addInstallments(int $loan, array $rows, int $first, int $from): void
    {
        $ins = $this->db->prepare('INSERT INTO loan_installments (loan_id, n, due_game_min, principal_cents, interest_cents) VALUES (?, ?, ?, ?, ?)');
        foreach ($rows as $k => $r) {
            $ins->execute([$loan, $first + $k, $from + ($k + 1) * Economy::MONTH_MIN, $r['principal'], $r['interest']]);
        }
    }

    private function nextNumber(int $loan): int
    {
        $q = $this->db->prepare('SELECT COALESCE(MAX(n), 0) + 1 FROM loan_installments WHERE loan_id = ?');
        $q->execute([$loan]);
        return (int) $q->fetchColumn();
    }

    private function closeIfPaid(int $loan, int $now): void
    {
        $this->db->prepare("UPDATE loans SET status = 'paid', closed_game_min = ? WHERE id = ?
                            AND NOT EXISTS (SELECT 1 FROM loan_installments WHERE loan_id = ? AND paid_game_min IS NULL)")->execute([$now, $loan, $loan]);
    }

    private function own(array $player, int $loanId): array
    {
        $q = $this->db->prepare("SELECT * FROM loans WHERE id = ? AND player_id = ? AND status <> 'paid' FOR UPDATE");
        $q->execute([$loanId, $player['id']]);
        return $q->fetch() ?: throw new GameError('err.loan_unknown');
    }

    /** @param array $o titular o préstamo */
    private function debtAccount(array $o): int
    {
        return $this->ledger->account($o['owner_type'], (int) $o['owner_id'], 'loan');
    }

    private function cashAccount(array $loan): int
    {
        return $this->ledger->account($loan['owner_type'], (int) $loan['owner_id'], 'cash');
    }

    private function bankAccount(): int
    {
        return $this->ledger->account('system', null, 'bank');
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
