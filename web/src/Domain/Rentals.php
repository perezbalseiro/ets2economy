<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Alquiler de vehículos y garajes, del sistema o de otro jugador.
 * - Cada mes se paga por adelantado y corre con el reloj de juego de quien alquila.
 * - Quien alquila lo devuelve cuando quiera, sin recuperar el mes pagado. El dueño puede no renovar: acaba con ese mes.
 * - Si no hay dinero para el mes siguiente, o quien alquila deja de jugar, vuelve a su dueño.
 * No lleva fianza: los golpes se descuentan del pago de cada trabajo.
 */
final class Rentals
{
    /** Un mes de pago, en minutos del reloj de juego (7 días). */
    public const MONTH_MIN = 10080;
    /** Alquiler mensual de un vehículo del sistema, sobre lo que vale ahora, y mínimo. */
    public const VEHICLE_RATE = 0.015;
    public const VEHICLE_MIN_CENTS = 40000;
    /** Alquiler mensual de un garaje del sistema, sobre su precio. */
    public const GARAGE_RATE = 0.005;
    /** Días reales sin que quien alquila llegue al siguiente pago: se entiende que ha dejado de jugar. */
    public const IDLE_DAYS = 30;

    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger)
    {
    }

    /** Alquiler mensual que pide el sistema, en euros enteros. */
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
     */
    public function start(array $player, string $asset, int $id, int $rentCents): int
    {
        $renter = (int) $player['id'];
        $cash = $this->ledger->account('player', $renter, 'cash');
        if ($this->ledger->balanceForUpdate($cash) < $rentCents) {
            throw new GameError('err.no_money');
        }
        $now = (int) $player['game_time_min'];
        $this->db->prepare('INSERT INTO rentals (asset, asset_id, renter_player_id, rent_cents, started_game_min, paid_until_game_min, start_km)
                            VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$asset, $id, $renter, $rentCents, $now, $now + self::MONTH_MIN, $this->odometer($asset, $id)]);
        $rental = (int) $this->db->lastInsertId();
        $this->charge($asset, $id, $renter, $rentCents, $now);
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
             WHERE r.status = 'active' AND ((r.renter_player_id = ? AND r.paid_until_game_min <= p.game_time_min)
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
        return $due !== [];
    }

    /** Termina ya todo lo que alquila un jugador que reinicia la cuenta. */
    public function endAllOf(int $playerId): void
    {
        $q = $this->db->prepare("SELECT id FROM rentals WHERE renter_player_id = ? AND status = 'active'");
        $q->execute([$playerId]);
        foreach ($q->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            if ($r = $this->lock((int) $id)) {
                $this->end($r, 'returned');
            }
        }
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
            $until += self::MONTH_MIN;
            $this->db->prepare('UPDATE rentals SET paid_until_game_min = ?, last_paid_at = NOW() WHERE id = ?')->execute([$until, $id]);
        }
    }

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

    private function charge(string $asset, int $id, int $renter, int $cents, int $gameTime): void
    {
        [$type, $ownerId] = $this->owner($asset, $id);
        $to = in_array($type, ['player', 'company'], true) ? $this->ledger->account($type, $ownerId, 'cash')
            : $this->ledger->account('system', null, $asset === 'vehicle' ? 'vehicle_dealer' : 'real_estate');
        $q = $this->db->prepare($asset === 'vehicle' ? "SELECT CONCAT(model, ' (', plate, ')') FROM vehicles WHERE id = ?"
            : 'SELECT c.name FROM garages g JOIN cities c ON c.code = g.city_code WHERE g.id = ?');
        $q->execute([$id]);
        $this->ledger->post((string) $q->fetchColumn(), [$this->ledger->account('player', $renter, 'cash') => -$cents, $to => $cents],
            $asset . '_rent', $id, $gameTime);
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
        $q = $this->db->prepare("SELECT * FROM rentals WHERE id = ? AND status = 'active' FOR UPDATE");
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
