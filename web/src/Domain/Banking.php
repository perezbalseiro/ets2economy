<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * El día a día con el banco: elegirlo, ahorro, tarjeta de crédito, depósitos y fondos. Los préstamos están en Loans.
 * Cada mes de juego el banco cierra cuentas (tick): paga intereses por el saldo medio, cobra su comisión y pasa el recibo de la tarjeta.
 *
 * Un titular ($o) es una cuenta de Wallets (scope, owner_type, owner_id, name, account) con los datos del jugador que hacen falta:
 * player_id, now (su reloj), deliveries y reputation.
 */
final class Banking
{
    /** Cuentas de dinero de un titular en el libro contable. Las deudas (card y loan) van en negativo. */
    public const KINDS = ['cash', 'savings', 'deposit', 'fund', 'card', 'loan'];
    public const MIN_INVEST_CENTS = 50000;
    public const MAX_INVESTMENTS = 12;
    /** Recibo mínimo de la tarjeta: esta parte de la deuda más los intereses, y nunca menos que esto. */
    public const CARD_MIN_RATE = 0.05;
    public const CARD_MIN_CENTS = 5000;
    /** Comisión por sacar dinero con la tarjeta. */
    public const CASH_ADVANCE_FEE = 0.03;
    public const CARD_MISSED_CENTS = 3000;
    public const CARD_MIN_LIMIT_CENTS = 30000;

    private readonly Banks $banks;

    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger)
    {
        $this->banks = new Banks($db);
    }

    // ------------------------------------------------------------------ titulares

    /** Titulares del jugador: él y su empresa si la tiene. @return array<string, array> por scope */
    public function owners(array $player): array
    {
        $out = [];
        foreach ((new Wallets($this->db, $this->ledger))->all((int) $player['id']) as $w) {
            $out[$w['scope']] = self::withPlayer($w, $player);
        }
        return $out;
    }

    /** @throws GameError si no tiene esa cuenta */
    public function owner(array $player, string $scope): array
    {
        return self::withPlayer((new Wallets($this->db, $this->ledger))->get((int) $player['id'], $scope), $player);
    }

    private static function withPlayer(array $wallet, array $player): array
    {
        return $wallet + ['player_id' => (int) $player['id'], 'now' => (int) $player['game_time_min'],
            'deliveries' => (int) $player['deliveries'], 'reputation' => (int) $player['reputation']];
    }

    /** Saldo de cada cuenta del titular. @return array<string, int> */
    public function balances(array $o): array
    {
        $q = $this->db->prepare('SELECT a.kind, SUM(p.amount_cents) FROM ledger_accounts a JOIN ledger_postings p ON p.account_id = a.id
                                 WHERE a.owner_type = ? AND a.owner_id = ? GROUP BY a.kind');
        $q->execute([$o['owner_type'], $o['owner_id']]);
        return array_intersect_key(array_map('intval', $q->fetchAll(\PDO::FETCH_KEY_PAIR)), array_flip(self::KINDS)) + array_fill_keys(self::KINDS, 0);
    }

    /** Condiciones de su banco; null si no ha elegido ninguno. */
    public function terms(array $o): ?array
    {
        $c = $this->banks->customer($o['owner_type'], $o['owner_id']);
        return $c ? $this->banks->conditions($c['bank_code'], $o['owner_type']) + $c : null;
    }

    // ------------------------------------------------------------------ elegir banco

    /** Abre cuenta en un banco o se cambia a él. Préstamos, depósitos y fondos siguen donde se firmaron. @throws GameError */
    public function join(array $o, string $code): void
    {
        if (!isset(Banks::ALL[$code])) {
            throw new GameError('err.bank_unknown');
        }
        $this->tx(function () use ($o, $code) {
            $this->ledger->balanceForUpdate($o['account']);
            $old = $this->banks->customer($o['owner_type'], $o['owner_id']);
            if ($old) {
                if ($old['bank_code'] === $code) {
                    throw new GameError('err.bank_same');
                }
                if ($o['now'] < (int) $old['since_game_min'] + Economy::MONTH_MIN) {
                    throw new GameError('err.bank_too_soon');
                }
                if ($this->balance($o, 'card') < 0) {
                    throw new GameError('err.bank_card_debt');
                }
                $this->db->prepare('DELETE FROM bank_cards WHERE owner_type = ? AND owner_id = ?')->execute([$o['owner_type'], $o['owner_id']]);
            }
            $this->db->prepare('REPLACE INTO bank_customers (owner_type, owner_id, bank_code, since_game_min, next_close_min) VALUES (?, ?, ?, ?, ?)')
                ->execute([$o['owner_type'], $o['owner_id'], $code, $o['now'], $o['now'] + Economy::MONTH_MIN]);
        });
    }

    // ------------------------------------------------------------------ ahorro

    /** Pasa dinero de la cuenta corriente a la de ahorro, o al revés. @throws GameError */
    public function save(array $o, int $cents, bool $in): void
    {
        $this->needBank($o);
        $savings = $this->account($o, 'savings');
        $this->move($in ? $o['account'] : $savings, $in ? $savings : $o['account'], $cents, 'bank_savings', $o);
    }

    /** Mueve dinero entre dos cuentas del titular comprobando que lo hay. */
    private function move(int $from, int $to, int $cents, string $type, array $o, ?int $ref = null): void
    {
        if ($cents <= 0) {
            throw new GameError('err.transfer_amount');
        }
        $this->tx(function () use ($from, $to, $cents, $type, $o, $ref) {
            if ($this->ledger->balanceForUpdate($from) < $cents) {
                throw new GameError('err.transfer_funds');
            }
            $this->ledger->post($o['name'], [$from => -$cents, $to => $cents], $type, $ref, $o['now']);
        });
    }

    // ------------------------------------------------------------------ tarjeta

    public function card(array $o): ?array
    {
        $q = $this->db->prepare('SELECT * FROM bank_cards WHERE owner_type = ? AND owner_id = ?');
        $q->execute([$o['owner_type'], $o['owner_id']]);
        $c = $q->fetch();
        return $c ? $c + ['debt' => -$this->balance($o, 'card')] : null;
    }

    /** Límite que le daría el banco: un mes de ingresos, hasta el máximo del banco. Cero si no se la da. */
    public static function cardLimit(array $terms, array $history): int
    {
        if ($history['overdue'] > 0 || $history['seized'] > 0 || $history['deliveries'] < $terms['deliveries']) {
            return 0;
        }
        $limit = intdiv(min($terms['card'], $history['income']), 10000) * 10000;
        return $limit >= self::CARD_MIN_LIMIT_CENTS ? $limit : 0;
    }

    /** Pide la tarjeta, o que revisen el límite de la que ya tiene. @throws GameError */
    public function requestCard(array $o, array $history): void
    {
        $terms = $this->needBank($o);
        $limit = self::cardLimit($terms, $history);
        if ($limit === 0) {
            throw new GameError('err.card_denied');
        }
        $this->tx(function () use ($o, $terms, $limit) {
            $this->ledger->balanceForUpdate($o['account']);
            $this->db->prepare('INSERT INTO bank_cards (owner_type, owner_id, limit_cents, rate_bp) VALUES (?, ?, ?, ?)
                                ON DUPLICATE KEY UPDATE limit_cents = GREATEST(limit_cents, VALUES(limit_cents))')
                ->execute([$o['owner_type'], $o['owner_id'], $limit, $terms['card_rate']]);
        });
    }

    public function configureCard(array $o, bool $payAll, bool $useExpenses): void
    {
        $this->db->prepare('UPDATE bank_cards SET pay_all = ?, use_expenses = ? WHERE owner_type = ? AND owner_id = ?')
            ->execute([(int) $payAll, (int) $useExpenses, $o['owner_type'], $o['owner_id']]);
    }

    public function cancelCard(array $o): void
    {
        $this->tx(function () use ($o) {
            $this->ledger->balanceForUpdate($this->account($o, 'card'));
            if ($this->balance($o, 'card') < 0) {
                throw new GameError('err.bank_card_debt');
            }
            $this->db->prepare('DELETE FROM bank_cards WHERE owner_type = ? AND owner_id = ?')->execute([$o['owner_type'], $o['owner_id']]);
        });
    }

    /** Paga parte de lo que se debe de la tarjeta (o todo, si se escribe de más). @throws GameError */
    public function payCard(array $o, int $cents): void
    {
        $this->tx(function () use ($o, $cents) {
            $account = $this->account($o, 'card');
            $debt = -$this->ledger->balanceForUpdate($account);
            if ($debt <= 0) {
                throw new GameError('err.card_no_debt');
            }
            $cents = min($cents, $debt);
            $this->move($o['account'], $account, $cents, 'card_payment', $o);
            $this->db->prepare('UPDATE bank_cards SET carried_cents = GREATEST(0, carried_cents - ?), missed = IF(?, 0, missed) WHERE owner_type = ? AND owner_id = ?')
                ->execute([$cents, (int) ($cents === $debt), $o['owner_type'], $o['owner_id']]);
        });
    }

    /** Saca dinero con la tarjeta: tiene comisión y genera intereses desde el primer mes. @throws GameError */
    public function cashAdvance(array $o, int $cents): void
    {
        if ($cents <= 0) {
            throw new GameError('err.transfer_amount');
        }
        $this->tx(function () use ($o, $cents) {
            $account = $this->account($o, 'card');
            $debt = -$this->ledger->balanceForUpdate($account);
            $card = $this->card($o) ?? throw new GameError('err.card_none');
            $fee = (int) round($cents * self::CASH_ADVANCE_FEE);
            if ($card['missed'] || $debt + $cents + $fee > (int) $card['limit_cents']) {
                throw new GameError('err.card_limit');
            }
            $this->ledger->post($o['name'], [$account => -$cents - $fee, $o['account'] => $cents, $this->bank() => $fee], 'card_cash', null, $o['now']);
            $this->db->prepare('UPDATE bank_cards SET carried_cents = carried_cents + ? WHERE owner_type = ? AND owner_id = ?')
                ->execute([$cents + $fee, $o['owner_type'], $o['owner_id']]);
        });
    }

    /**
     * Cuenta con la que se paga un gasto corriente (gasóleo, peajes, multas, taller): la tarjeta, si el titular la usa para eso y cabe
     * en su límite; si no, la corriente. Deja bloqueada la cuenta que devuelve si hay una transacción abierta.
     */
    public function payer(string $ownerType, int $ownerId, int $cents): int
    {
        $q = $this->db->prepare('SELECT limit_cents FROM bank_cards WHERE owner_type = ? AND owner_id = ? AND use_expenses = 1 AND missed = 0');
        $q->execute([$ownerType, $ownerId]);
        $limit = $q->fetchColumn();
        if ($limit !== false) {
            $card = $this->ledger->account($ownerType, $ownerId, 'card');
            if ((int) $limit + $this->ledger->balanceForUpdate($card) >= $cents) {
                return $card;
            }
        }
        return $this->ledger->account($ownerType, $ownerId, 'cash');
    }

    // ------------------------------------------------------------------ depósitos y fondos

    /** @return list<array> inversiones del titular, las abiertas primero */
    public function investments(array $o): array
    {
        $q = $this->db->prepare('SELECT * FROM bank_investments WHERE owner_type = ? AND owner_id = ? ORDER BY closed_game_min IS NOT NULL, id DESC LIMIT 50');
        $q->execute([$o['owner_type'], $o['owner_id']]);
        return array_map(static fn (array $r) => ['history' => $r['history'] === null ? [] : (array) json_decode($r['history'], true)] + $r, $q->fetchAll());
    }

    /** Intereses que pagará un depósito al vencer. */
    public static function depositInterest(int $cents, int $rateBp, int $months): int
    {
        return (int) round($cents * $rateBp / 120000 * $months);
    }

    /** Contrata un depósito ($product = 'deposit', con plazo) o un fondo. @throws GameError */
    public function invest(array $o, string $product, int $cents, int $months = 0): void
    {
        $terms = $this->needBank($o);
        $deposit = $product === 'deposit';
        if ($deposit ? !isset($terms['deposits'][$months]) : !in_array($product, $terms['funds'], true)) {
            throw new GameError('err.invest_product');
        }
        if ($cents < self::MIN_INVEST_CENTS) {
            throw new GameError('err.invest_min');
        }
        $this->tx(function () use ($o, $terms, $deposit, $product, $cents, $months) {
            $this->ledger->balanceForUpdate($o['account']);
            $q = $this->db->prepare('SELECT COUNT(*) FROM bank_investments WHERE owner_type = ? AND owner_id = ? AND closed_game_min IS NULL');
            $q->execute([$o['owner_type'], $o['owner_id']]);
            if ((int) $q->fetchColumn() >= self::MAX_INVESTMENTS) {
                throw new GameError('err.invest_max');
            }
            $this->db->prepare(
                'INSERT INTO bank_investments (owner_type, owner_id, bank_code, product, amount_cents, value_cents, rate_bp, months, history, started_game_min, next_game_min)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$o['owner_type'], $o['owner_id'], $terms['code'], $product, $cents, $cents, $deposit ? $terms['deposits'][$months] : $terms['fund_fee'],
                $deposit ? $months : null, $deposit ? null : json_encode([$cents]), $o['now'], $o['now'] + ($deposit ? $months : 1) * Economy::MONTH_MIN]);
            $id = (int) $this->db->lastInsertId();
            $this->move($o['account'], $this->account($o, $deposit ? 'deposit' : 'fund'), $cents, $deposit ? 'deposit_open' : 'fund_buy', $o, $id);
        });
    }

    /** Vende un fondo por lo que vale o cancela un depósito antes de tiempo, sin intereses. Devuelve lo que se recupera. @throws GameError */
    public function withdraw(array $o, int $id): int
    {
        return $this->tx(function () use ($o, $id) {
            $q = $this->db->prepare('SELECT * FROM bank_investments WHERE id = ? AND owner_type = ? AND owner_id = ? AND closed_game_min IS NULL FOR UPDATE');
            $q->execute([$id, $o['owner_type'], $o['owner_id']]);
            $i = $q->fetch() ?: throw new GameError('err.invest_gone');
            $this->closeInvestment($o, $i, $o['now']);
            return (int) $i['value_cents'];
        });
    }

    private function closeInvestment(array $o, array $i, int $now): void
    {
        $deposit = $i['product'] === 'deposit';
        $value = (int) $i['value_cents'];
        if ($value > 0) {
            $this->ledger->post($o['name'], [$this->account($o, $deposit ? 'deposit' : 'fund') => -$value, $o['account'] => $value], $deposit ? 'deposit_close' : 'fund_sell', (int) $i['id'], $now);
        }
        $this->db->prepare('UPDATE bank_investments SET closed_game_min = ? WHERE id = ?')->execute([$now, $i['id']]);
    }

    /** Rentabilidad de un fondo en un mes, ya sin la comisión. $z: número al azar de una normal (0, 1). */
    public static function fundReturn(string $fund, int $feeBp, float $z): float
    {
        $f = Banks::FUNDS[$fund];
        return $f['mean'] / 12 + $f['risk'] * max(-3.0, min(3.0, $z)) - $feeBp / 120000;
    }

    private static function normal(): float
    {
        $u = random_int(1, 1_000_000) / 1_000_000;
        return sqrt(-2 * log($u)) * cos(2 * M_PI * random_int(0, 999_999) / 1_000_000);
    }

    // ------------------------------------------------------------------ paso del tiempo

    /**
     * Cierra los meses que hayan pasado en el reloj del jugador, vence depósitos y mueve los fondos. Con un porte en marcha espera a la
     * entrega: cambiar el saldo obligaría a recargar la partida.
     *
     * @return bool si había algo pendiente
     */
    public function tick(int $playerId): bool
    {
        $mine = "((x.owner_type = 'player' AND x.owner_id = p.id) OR (x.owner_type = 'company' AND x.owner_id = (SELECT c.id FROM companies c WHERE c.owner_player_id = p.id)))";
        $q = $this->db->prepare(
            "SELECT p.* FROM players p WHERE p.id = ? AND (EXISTS (SELECT 1 FROM bank_customers x WHERE x.next_close_min <= p.game_time_min AND {$mine})
                OR EXISTS (SELECT 1 FROM bank_investments x WHERE x.closed_game_min IS NULL AND x.next_game_min <= p.game_time_min AND {$mine}))"
        );
        $q->execute([$playerId]);
        $player = $q->fetch();
        if (!$player || $this->busy($playerId)) {
            return false;
        }
        foreach ($this->owners($player) as $o) {
            $this->tx(function () use ($o) {
                $this->ledger->balanceForUpdate($o['account']);
                $this->tickInvestments($o);
                // Se lee ya bloqueado: dos páginas abiertas a la vez no cierran el mismo mes dos veces
                $q = $this->db->prepare('SELECT * FROM bank_customers WHERE owner_type = ? AND owner_id = ? FOR UPDATE');
                $q->execute([$o['owner_type'], $o['owner_id']]);
                if (!$c = $q->fetch()) {
                    return;
                }
                $terms = $this->banks->conditions($c['bank_code'], $o['owner_type']);
                for ($close = (int) $c['next_close_min']; $close <= $o['now']; $close += Economy::MONTH_MIN) {
                    $this->closeMonth($o, $terms, $close);
                }
                $this->db->prepare('UPDATE bank_customers SET next_close_min = ? WHERE owner_type = ? AND owner_id = ?')->execute([$close, $o['owner_type'], $o['owner_id']]);
            });
        }
        return true;
    }

    /** ¿Está en medio de un porte? */
    public function busy(int $playerId): bool
    {
        $q = $this->db->prepare("SELECT 1 FROM jobs WHERE assigned_player_id = ? AND status = 'in_progress' LIMIT 1");
        $q->execute([$playerId]);
        return $q->fetchColumn() || (new VehicleState($this->db))->driving($playerId);
    }

    private function closeMonth(array $o, array $terms, int $close): void
    {
        $bank = $this->bank();
        $name = $terms['code'];
        foreach (['cash' => $terms['checking'], 'savings' => $terms['savings']] as $kind => $bp) {
            $account = $this->account($o, $kind);
            $average = $bp > 0 ? $this->average($account, $close) : 0;
            $interest = (int) floor(min($average, $terms['savings_cap']) * $bp / 120000);
            if ($interest > 0) {
                $this->ledger->post($name, [$bank => -$interest, $account => $interest], 'bank_interest', null, $close);
            }
        }
        $fee = min($terms['fee'], max(0, $this->ledger->balance($o['account'])));
        if ($fee > 0) {
            $this->ledger->post($name, [$o['account'] => -$fee, $bank => $fee], 'bank_fee', null, $close);
        }
        $this->closeCard($o, $close);
    }

    /** Saldo medio del mes que acaba en $close: cada apunte cuenta por la parte del mes que ha estado en la cuenta. */
    private function average(int $account, int $close): int
    {
        $q = $this->db->prepare(
            'SELECT COALESCE(SUM(p.amount_cents * (? - GREATEST(COALESCE(t.game_time_min, 0), ?)) / ' . Economy::MONTH_MIN . '), 0)
             FROM ledger_postings p JOIN ledger_transactions t ON t.id = p.transaction_id WHERE p.account_id = ? AND COALESCE(t.game_time_min, 0) < ?'
        );
        $q->execute([$close, $close - Economy::MONTH_MIN, $account, $close]);
        return max(0, (int) $q->fetchColumn());
    }

    /** Recibo del mes: todo o el mínimo. Si no hay dinero cobra lo que pueda, y la tarjeta se bloquea hasta ponerse al día. */
    private function closeCard(array $o, int $close): void
    {
        $card = $this->card($o);
        if (!$card || $card['debt'] <= 0) {
            return;
        }
        $account = $this->account($o, 'card');
        $interest = (int) round(min((int) $card['carried_cents'], $card['debt']) * (int) $card['rate_bp'] / 120000);
        if ($interest > 0) {
            $this->ledger->post($o['name'], [$account => -$interest, $this->bank() => $interest], 'card_interest', null, $close);
        }
        $debt = $card['debt'] + $interest;
        $due = $card['pay_all'] ? $debt : min($debt, max(self::CARD_MIN_CENTS, (int) ceil($debt * self::CARD_MIN_RATE) + $interest));
        $paid = max(0, min($due, $this->ledger->balance($o['account'])));
        if ($paid > 0) {
            $this->ledger->post($o['name'], [$o['account'] => -$paid, $account => $paid], 'card_payment', null, $close);
        }
        $missed = $paid < $due;
        if ($missed) {
            $this->ledger->post($o['name'], [$account => -self::CARD_MISSED_CENTS, $this->bank() => self::CARD_MISSED_CENTS], 'card_fee', null, $close);
            $debt += self::CARD_MISSED_CENTS;
        }
        $this->db->prepare('UPDATE bank_cards SET carried_cents = ?, missed = IF(?, LEAST(missed + 1, 250), 0) WHERE owner_type = ? AND owner_id = ?')
            ->execute([$debt - $paid, (int) $missed, $o['owner_type'], $o['owner_id']]);
    }

    private function tickInvestments(array $o): void
    {
        $q = $this->db->prepare('SELECT * FROM bank_investments WHERE owner_type = ? AND owner_id = ? AND closed_game_min IS NULL AND next_game_min <= ? FOR UPDATE');
        $q->execute([$o['owner_type'], $o['owner_id'], $o['now']]);
        foreach ($q->fetchAll() as $i) {
            if ($i['product'] === 'deposit') {
                $end = (int) $i['next_game_min'];
                $interest = self::depositInterest((int) $i['amount_cents'], (int) $i['rate_bp'], (int) $i['months']);
                if ($interest > 0) {
                    $this->ledger->post($i['bank_code'], [$this->bank() => -$interest, $o['account'] => $interest], 'deposit_interest', (int) $i['id'], $end);
                }
                $this->closeInvestment($o, $i, $end);
                continue;
            }
            $history = (array) json_decode((string) $i['history'], true);
            $value = (int) $i['value_cents'];
            $fund = $this->account($o, 'fund');
            for ($at = (int) $i['next_game_min']; $at <= $o['now']; $at += Economy::MONTH_MIN) {
                $gain = max(-$value, (int) round($value * self::fundReturn($i['product'], (int) $i['rate_bp'], self::normal())));
                if ($gain !== 0) {
                    $this->ledger->post($i['product'], [$fund => $gain, $this->ledger->account('system', null, 'market') => -$gain], 'fund_gain', (int) $i['id'], $at);
                }
                $value += $gain;
                $history[] = $value;
            }
            $this->db->prepare('UPDATE bank_investments SET value_cents = ?, history = ?, next_game_min = ? WHERE id = ?')
                ->execute([$value, json_encode(array_slice($history, -36)), $at, $i['id']]);
        }
    }

    // ------------------------------------------------------------------ internos

    /** Borra lo que tiene un titular con los bancos (reinicio de la cuenta). El dinero lo cierra quien llama. */
    public function forget(string $ownerType, int $ownerId): void
    {
        foreach (['bank_customers', 'bank_cards', 'bank_investments', 'loans'] as $table) {
            $this->db->prepare("DELETE FROM {$table} WHERE owner_type = ? AND owner_id = ?")->execute([$ownerType, $ownerId]);
        }
    }

    private function needBank(array $o): array
    {
        return $this->terms($o) ?? throw new GameError('err.bank_needed');
    }

    private function account(array $o, string $kind): int
    {
        return $kind === 'cash' ? $o['account'] : $this->ledger->account($o['owner_type'], $o['owner_id'], $kind);
    }

    private function balance(array $o, string $kind): int
    {
        return $this->ledger->balance($this->account($o, $kind));
    }

    private function bank(): int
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
