<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Alquiler de vehículos y garajes, del sistema o de otro jugador.
 * - Cada mes (Economy::MONTH_MIN) se paga por adelantado y corre con el reloj de juego de quien alquila.
 * - Quien alquila lo devuelve cuando quiera, sin recuperar el mes pagado. El dueño puede no renovar: acaba con ese mes.
 * - Si no hay dinero para el mes siguiente, o quien alquila deja de jugar, vuelve a su dueño.
 * No lleva fianza: los golpes se descuentan del pago de cada trabajo.
 *
 * Los vehículos del sistema los alquila una financiera (rentals.lender, ver Lenders) y su contrato añade fianza, permanencia, kilómetros
 * incluidos y recargos por impago, tal como se firmaron (rentals.terms).
 */
final class Rentals
{
    /** Alquiler mensual que se sugiere a quien anuncia su vehículo, sobre lo que vale ahora, y mínimo. */
    public const VEHICLE_RATE = 0.015;
    public const VEHICLE_MIN_CENTS = 40000;
    /** Alquiler mensual de un garaje del sistema, sobre su precio. */
    public const GARAGE_RATE = 0.005;
    /** Días reales sin que quien alquila llegue al siguiente pago: se entiende que ha dejado de jugar. */
    public const IDLE_DAYS = 30;

    /** Lo que ha pasado en settle() con las financieras: meses que no se han podido pagar y vehículos retirados. */
    public array $events = ['missed' => 0, 'withdrawn' => 0];

    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger)
    {
    }

    /** Alquiler mensual orientativo de un vehículo, en euros enteros. */
    public static function vehicleRent(int $valueCents): int
    {
        return max(self::VEHICLE_MIN_CENTS, (int) round($valueCents * self::VEHICLE_RATE / 100) * 100);
    }

    public static function garageRent(int $priceCents): int
    {
        return (int) round($priceCents * self::GARAGE_RATE / 100) * 100;
    }

    /**
     * Empieza el alquiler y cobra el primer mes. Quien llama comprueba antes que se puede alquilar y tiene la fila bloqueada, dentro de
     * una transacción.
     *
     * @param ?array $offer condiciones de la financiera (Lenders::offer); null entre jugadores y en los garajes
     */
    public function start(array $player, string $asset, int $id, int $rentCents, ?array $offer = null): int
    {
        $renter = (int) $player['id'];
        $cash = $this->ledger->account('player', $renter, 'cash');
        if ($this->ledger->balanceForUpdate($cash) < ($offer['today'] ?? $rentCents)) {
            throw new GameError('err.no_money');
        }
        $now = (int) $player['game_time_min'];
        $km = $this->odometer($asset, $id);
        $deposit = (int) ($offer['deposit'] ?? 0);
        $lender = $offer['lender'] ?? null;
        $this->db->prepare('INSERT INTO rentals (asset, asset_id, renter_player_id, lender, terms, rent_cents, deposit_cents, started_game_min,
                                                 paid_until_game_min, start_km, billed_km) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$asset, $id, $renter, $lender, $offer ? json_encode($offer['terms']) : null, $rentCents, $deposit, $now, $now + Economy::MONTH_MIN, $km, $km]);
        $rental = (int) $this->db->lastInsertId();
        $this->charge($asset, $id, $renter, $rentCents, $now, $lender);
        if ($deposit > 0) {
            $this->ledger->post($this->label($asset, $id), [$cash => -$deposit, $this->deposits() => $deposit], 'vehicle_deposit', $id, $now);
        }
        $this->setRenter($asset, $id, $renter);
        return $rental;
    }

    /** Alquiler en vigor de un vehículo o garaje, con el nombre de quien lo alquila. */
    public function active(string $asset, int $id): ?array
    {
        $q = $this->db->prepare("SELECT r.*, u.display_name AS renter_name FROM rentals r JOIN players p ON p.id = r.renter_player_id
                                 JOIN users u ON u.id = p.user_id WHERE r.asset = ? AND r.asset_id = ? AND r.status = 'active'");
        $q->execute([$asset, $id]);
        return $q->fetch() ?: null;
    }

    /** Quien alquila lo devuelve ya. */
    public function giveBack(array $player, int $rentalId): void
    {
        $this->tx(function () use ($player, $rentalId) {
            $r = $this->lock($rentalId);
            if (!$r || (int) $r['renter_player_id'] !== (int) $player['id']) {
                throw new GameError('err.rental_gone');
            }
            if ($r['asset'] === 'vehicle' && $this->working((int) $player['id'])) {
                throw new GameError('err.rental_job');
            }
            if ($r['lender'] !== null) {
                $this->endLease($r, 'returned', (int) $player['game_time_min']);
                return;
            }
            $this->end($r, 'returned');
        });
    }

    /** El dueño decide si se renueva al acabar el mes pagado. */
    public function setNotice(array $player, int $rentalId, bool $notice): void
    {
        $this->tx(function () use ($player, $rentalId, $notice) {
            $r = $this->lock($rentalId);
            if (!$r || $this->owner($r['asset'], (int) $r['asset_id']) !== ['player', (int) $player['id']]) {
                throw new GameError('err.rental_gone');
            }
            $this->db->prepare('UPDATE rentals SET notice = ? WHERE id = ?')->execute([(int) $notice, $rentalId]);
        });
    }

    /**
     * El sistema se ha quedado con el vehículo (embargo o reinicio de su dueño). Quien lo tenga alquilado termina el mes pagado y después
     * pasa a los usados del concesionario.
     *
     * @return bool false si no estaba alquilado
     */
    public function repossessed(int $vehicleId): bool
    {
        return $this->endWithMonth('vehicle', $vehicleId);
    }

    /** Lo mismo con cualquier cosa alquilada: no se renueva. @return bool false si no estaba alquilada */
    public function endWithMonth(string $asset, int $id): bool
    {
        $q = $this->db->prepare("UPDATE rentals SET notice = 1 WHERE asset = ? AND asset_id = ? AND status = 'active'");
        $q->execute([$asset, $id]);
        return $this->active($asset, $id) !== null;
    }

    /**
     * Cobra los meses vencidos de lo que alquila el jugador y termina lo que toque. También recupera lo de quien lleva
     * IDLE_DAYS sin jugar. Se llama al abrir la web y con lo que manda el programa.
     *
     * @return bool si había algo pendiente
     */
    public function settle(int $playerId): bool
    {
        $q = $this->db->prepare(
            "SELECT r.id FROM rentals r JOIN players p ON p.id = r.renter_player_id
             WHERE r.status = 'active' AND ((r.renter_player_id = ? AND (r.paid_until_game_min <= p.game_time_min OR r.debt_cents > 0))
                                            OR r.last_paid_at < NOW() - INTERVAL " . self::IDLE_DAYS . ' DAY) ORDER BY r.paid_until_game_min'
        );
        $q->execute([$playerId]);
        $due = $q->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($due as $id) {
            try {
                $this->tx(fn () => $this->settleOne((int) $id));
            } catch (GameError) {
                // Va de viaje con él en ETS2: termina cuando pare
            }
        }
        $q = $this->db->prepare("SELECT id FROM rentals WHERE renter_player_id = ? AND status <> 'active' AND debt_cents > 0");
        $q->execute([$playerId]);
        $debts = $q->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($debts as $id) {
            $this->tx(fn () => $this->collectDebt((int) $id));
        }
        return $due !== [] || $debts !== [];
    }

    /** Termina ya todo lo que alquila un jugador que reinicia la cuenta. Pierde las fianzas, y sus deudas e impagos se olvidan. */
    public function endAllOf(int $playerId): void
    {
        $q = $this->db->prepare("SELECT id FROM rentals WHERE renter_player_id = ? AND status = 'active'");
        $q->execute([$playerId]);
        foreach ($q->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            if ($r = $this->lock((int) $id)) {
                if ((int) $r['deposit_cents'] > 0) {
                    $this->ledger->post($this->label($r['asset'], (int) $r['asset_id']), [$this->deposits() => -(int) $r['deposit_cents'],
                        $this->lenderAccount($r['lender']) => (int) $r['deposit_cents']], 'vehicle_deposit', (int) $r['asset_id']);
                }
                $this->end($r, 'returned');
            }
        }
        $this->db->prepare('UPDATE rentals SET debt_cents = 0, ended_game_min = NULL WHERE renter_player_id = ?')->execute([$playerId]);
    }

    private function settleOne(int $id): void
    {
        $r = $this->lock($id);
        if (!$r) {
            return; // otra petición se ha adelantado
        }
        $renter = (int) $r['renter_player_id'];
        $q = $this->db->prepare('SELECT game_time_min FROM players WHERE id = ?');
        $q->execute([$renter]);
        $now = (int) $q->fetchColumn();
        $until = (int) $r['paid_until_game_min'];
        if ($r['lender'] !== null) {
            $this->settleLease($r, $now);
            return;
        }
        if ($until > $now) {
            $this->end($r, 'idle');
            return;
        }
        // Con un trabajo a medias no se le quita el camión: se arregla al entregar
        $working = $r['asset'] === 'vehicle' && $this->working($renter);
        if ($r['notice']) {
            if (!$working) {
                $this->end($r, 'ended');
            }
            return;
        }
        $cash = $this->ledger->account('player', $renter, 'cash');
        $rent = (int) $r['rent_cents'];
        while ($until <= $now) {
            if ($this->ledger->balanceForUpdate($cash) < $rent) {
                if (!$working) {
                    $this->end($r, 'unpaid');
                }
                return;
            }
            $this->charge($r['asset'], (int) $r['asset_id'], $renter, $rent, $until);
            $until += Economy::MONTH_MIN;
            $this->db->prepare('UPDATE rentals SET paid_until_game_min = ?, last_paid_at = NOW() WHERE id = ?')->execute([$until, $id]);
        }
    }

    // ------------------------------------------------------------------ financieras

    /**
     * Lo que cuesta devolver hoy un vehículo a su financiera: deuda, meses de permanencia que falten y kilómetros de más, menos la fianza.
     * 'total' negativo es lo que devuelve la financiera.
     *
     * @return array{debt:int, months:int, penalty:int, over_km:int, km_cost:int, deposit:int, total:int}
     */
    public static function exitCost(array $r, int $odometer): array
    {
        $t = self::terms($r);
        $months = max(0, (int) ceil(((int) $r['started_game_min'] + $t['term'] * Economy::MONTH_MIN - (int) $r['paid_until_game_min']) / Economy::MONTH_MIN));
        $over = max(0, $odometer - (int) $r['billed_km'] - $t['km']);
        $out = ['debt' => (int) $r['debt_cents'], 'months' => $months, 'penalty' => intdiv($months * (int) $r['rent_cents'] * $t['exit'], 100),
            'over_km' => $over, 'km_cost' => $over * $t['km_cents'], 'deposit' => (int) $r['deposit_cents']];
        return $out + ['total' => $out['debt'] + $out['penalty'] + $out['km_cost'] - $out['deposit']];
    }

    /** Condiciones firmadas de un contrato con financiera. @return array{term:int, exit:int, late:int, seize:int, km:int, km_cents:int} */
    public static function terms(array $r): array
    {
        return array_map('intval', (array) json_decode((string) $r['terms'], true));
    }

    /**
     * Factura los meses vencidos de un contrato con financiera. El que no se puede pagar se queda como deuda con recargo; con demasiados,
     * la financiera se lleva el vehículo. Con un trabajo a medias espera a la entrega.
     */
    private function settleLease(array $r, int $now): void
    {
        $renter = (int) $r['renter_player_id'];
        if ($this->working($renter)) {
            return;
        }
        $until = (int) $r['paid_until_game_min'];
        if ($until > $now && $r['idle']) {
            $this->endLease($r, 'idle', $now);
            return;
        }
        $id = (int) $r['asset_id'];
        $t = self::terms($r);
        $balance = $this->ledger->balanceForUpdate($this->ledger->account('player', $renter, 'cash'));
        $debt = (int) $r['debt_cents'];
        $missed = (int) $r['missed'];
        if ($debt > 0 && $balance >= $debt) {
            $this->charge('vehicle', $id, $renter, $debt, $now, $r['lender'], 'vehicle_rent_late');
            $balance -= $debt;
            $debt = $missed = 0;
        }
        $km = (int) $this->odometer('vehicle', $id);
        $billed = (int) $r['billed_km'];
        while ($until <= $now && $missed < $t['seize']) {
            // Si vencen varios meses a la vez, cada uno trae sus kilómetros incluidos y lo que sobre se factura en el último
            $last = $until + Economy::MONTH_MIN > $now;
            $over = $last ? max(0, $km - $billed - $t['km']) : 0;
            $billed = $last ? $km : min($km, $billed + $t['km']);
            $bill = (int) $r['rent_cents'] + $over * $t['km_cents'];
            if ($debt === 0 && $balance >= $bill) {
                $this->charge('vehicle', $id, $renter, $bill, $until, $r['lender']);
                $balance -= $bill;
            } else {
                $debt = (int) round(($debt + $bill) * (1 + $t['late'] / 100));
                $missed++;
                $this->events['missed']++;
            }
            $until += Economy::MONTH_MIN;
        }
        $this->db->prepare('UPDATE rentals SET paid_until_game_min = ?, debt_cents = ?, missed = ?, billed_km = ?,
                                   last_paid_at = IF(? > paid_until_game_min, NOW(), last_paid_at) WHERE id = ?')
            ->execute([$until, $debt, $missed, $billed, $until, $r['id']]);
        if ($missed >= $t['seize']) {
            $this->endLease(['paid_until_game_min' => $until, 'debt_cents' => $debt, 'billed_km' => $billed] + $r, 'unpaid', $now);
            $this->events['withdrawn']++;
        }
    }

    /**
     * Acaba un contrato con financiera y se ajusta la fianza. Quien lo devuelve tiene que poder pagar lo que falte; si se lo retiran, lo que
     * no cubra la fianza queda como deuda. A quien deja de jugar no se le cobra la permanencia.
     */
    private function endLease(array $r, string $status, int $now): void
    {
        $vehicle = (int) $r['asset_id'];
        $cost = self::exitCost($r, (int) $this->odometer('vehicle', $vehicle));
        $owed = $cost['debt'] + $cost['km_cost'] + ($status === 'idle' ? 0 : $cost['penalty']);
        $covered = min($owed, $cost['deposit']);
        $left = $owed - $covered;
        $cash = $this->ledger->account('player', (int) $r['renter_player_id'], 'cash');
        if ($left > 0 && $this->ledger->balanceForUpdate($cash) >= $left) {
            $this->charge('vehicle', $vehicle, (int) $r['renter_player_id'], $left, $now, $r['lender'], 'vehicle_rent_exit');
            $left = 0;
        } elseif ($left > 0 && $status === 'returned') {
            throw new GameError('err.rental_exit_money');
        }
        if ($cost['deposit'] > 0) {
            $this->ledger->post($this->label('vehicle', $vehicle), [$this->deposits() => -$cost['deposit'], $cash => $cost['deposit'] - $covered,
                $this->lenderAccount($r['lender']) => $covered], 'vehicle_deposit', $vehicle, $now);
        }
        $this->end($r, $status);
        $this->db->prepare('UPDATE rentals SET debt_cents = ?, ended_game_min = ? WHERE id = ?')->execute([$left, $now, $r['id']]);
    }

    /** Lo que quedó a deber de un contrato acabado se paga en cuanto hay dinero para todo. */
    private function collectDebt(int $id): void
    {
        $q = $this->db->prepare('SELECT r.*, p.game_time_min FROM rentals r JOIN players p ON p.id = r.renter_player_id WHERE r.id = ? AND r.debt_cents > 0 FOR UPDATE');
        $q->execute([$id]);
        $r = $q->fetch();
        if (!$r || $this->working((int) $r['renter_player_id'])) {
            return;
        }
        $debt = (int) $r['debt_cents'];
        if ($this->ledger->balanceForUpdate($this->ledger->account('player', (int) $r['renter_player_id'], 'cash')) >= $debt) {
            $this->charge('vehicle', (int) $r['asset_id'], (int) $r['renter_player_id'], $debt, (int) $r['game_time_min'], $r['lender'], 'vehicle_rent_late');
            $this->db->prepare('UPDATE rentals SET debt_cents = 0 WHERE id = ?')->execute([$id]);
        }
    }

    /** Contratos con financieras de un jugador: en vigor y los acabados con deuda. */
    public function leases(int $playerId): array
    {
        $q = $this->db->prepare("SELECT r.*, ve.model, ve.plate, ve.kind, ve.odometer_km, m.name AS model_name, m.name_en AS model_name_en, m.slug AS model_slug
                                 FROM rentals r JOIN vehicles ve ON ve.id = r.asset_id LEFT JOIN vehicle_models m ON m.code = ve.model_code
                                 WHERE r.renter_player_id = ? AND r.asset = 'vehicle' AND r.lender IS NOT NULL AND (r.status = 'active' OR r.debt_cents > 0)
                                 ORDER BY r.status <> 'active', r.id");
        $q->execute([$playerId]);
        return $q->fetchAll();
    }

    private function lenderAccount(string $lender): int
    {
        return $this->ledger->account('system', null, 'lender_' . $lender);
    }

    private function deposits(): int
    {
        return $this->ledger->account('system', null, 'lease_deposits');
    }

    // ------------------------------------------------------------------ internos

    private function end(array $r, string $status): void
    {
        $id = (int) $r['asset_id'];
        $km = $this->odometer($r['asset'], $id);
        $this->db->prepare('UPDATE rentals SET status = ?, end_km = ?, ended_at = NOW() WHERE id = ?')->execute([$status, $km, $r['id']]);
        $this->setRenter($r['asset'], $id, null);
        // Lo del sistema vuelve a estar disponible: el vehículo, como usado; el garaje queda libre en su ciudad
        if ($r['asset'] === 'vehicle') {
            if ($this->owner('vehicle', $id)[0] === 'dealer') {
                (new VehicleMarket($this->db, $this->ledger))->putInDealerStock($id);
            }
        } else {
            $this->db->prepare('DELETE FROM garages WHERE id = ? AND owner_player_id IS NULL AND owner_company_id IS NULL')->execute([$id]);
        }
    }

    /** Paga al dueño o, si hay financiera, a ella. */
    private function charge(string $asset, int $id, int $renter, int $cents, int $gameTime, ?string $lender = null, ?string $reference = null): void
    {
        if ($lender !== null) {
            $to = $this->lenderAccount($lender);
        } else {
            [$type, $ownerId] = $this->owner($asset, $id);
            $to = in_array($type, ['player', 'company'], true) ? $this->ledger->account($type, $ownerId, 'cash')
                : $this->ledger->account('system', null, $asset === 'vehicle' ? 'vehicle_dealer' : 'real_estate');
        }
        $this->ledger->post($this->label($asset, $id), [$this->ledger->account('player', $renter, 'cash') => -$cents, $to => $cents],
            $reference ?? $asset . '_rent', $id, $gameTime);
    }

    /** Concepto contable: modelo y matrícula, o la ciudad del garaje. */
    private function label(string $asset, int $id): string
    {
        $q = $this->db->prepare($asset === 'vehicle' ? "SELECT CONCAT(model, ' (', plate, ')') FROM vehicles WHERE id = ?"
            : 'SELECT c.name FROM garages g JOIN cities c ON c.code = g.city_code WHERE g.id = ?');
        $q->execute([$id]);
        return (string) $q->fetchColumn();
    }

    /** @return array{0:string, 1:?int} tipo ('player', 'company', 'dealer' o 'system') e id */
    private function owner(string $asset, int $id): array
    {
        $q = $this->db->prepare($asset === 'vehicle' ? 'SELECT owner_type, owner_id FROM vehicles WHERE id = ?'
            : "SELECT CASE WHEN owner_player_id IS NOT NULL THEN 'player' WHEN owner_company_id IS NOT NULL THEN 'company' ELSE 'system' END,
                      COALESCE(owner_player_id, owner_company_id) FROM garages WHERE id = ?");
        $q->execute([$id]);
        [$type, $owner] = $q->fetch(\PDO::FETCH_NUM);
        return [$type, $owner === null ? null : (int) $owner];
    }

    private function setRenter(string $asset, int $id, ?int $renter): void
    {
        $state = new VehicleState($this->db);
        if ($asset === 'vehicle') {
            $state->release($id);
        }
        $this->db->prepare('UPDATE ' . ($asset === 'vehicle' ? 'vehicles' : 'garages') . ' SET renter_player_id = ? WHERE id = ?')->execute([$renter, $id]);
        if ($asset === 'vehicle' && $renter !== null) {
            $state->adopt($renter, $id);
        }
    }

    private function odometer(string $asset, int $id): ?int
    {
        if ($asset !== 'vehicle') {
            return null;
        }
        $q = $this->db->prepare('SELECT odometer_km FROM vehicles WHERE id = ?');
        $q->execute([$id]);
        return (int) $q->fetchColumn();
    }

    private function working(int $playerId): bool
    {
        return (new JobBoard($this->db, $this->ledger))->active($playerId) !== null;
    }

    private function lock(int $id): ?array
    {
        $q = $this->db->prepare("SELECT *, last_paid_at < NOW() - INTERVAL " . self::IDLE_DAYS . " DAY AS idle FROM rentals WHERE id = ? AND status = 'active' FOR UPDATE");
        $q->execute([$id]);
        return $q->fetch() ?: null;
    }

    private function tx(callable $fn): void
    {
        $own = !$this->db->inTransaction();
        if ($own) {
            $this->db->beginTransaction();
        }
        try {
            $fn();
            if ($own) {
                $this->db->commit();
            }
        } catch (\Throwable $e) {
            if ($own) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
