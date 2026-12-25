<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Seguros del conductor y de sus vehículos.
 * - third (terceros): obligatorio con camión propio; paga los daños a otros. full (todo riesgo): además, los golpes del vehículo.
 * - cargo (carga): lo que reclama el dueño de la mercancía. hired (vehículo ajeno): los daños cobrados por un vehículo que no es suyo.
 * El jugador paga siempre primero (taller, descuento o reclamación) y la aseguradora le devuelve el dinero menos la franquicia si
 * da el parte. Cada parte sube el coeficiente con el que se renueva. El desgaste y el mantenimiento no los cubre nadie.
 * Precios de referencia: Observatorio de Costes del Transporte de Mercancías por Carretera (Ministerio de Transportes, julio de 2026),
 * ajustados a los kilómetros de un año de juego. Coeficiente: el bonus-malus francés.
 */
final class Insurance
{
    /** Un año de juego: 12 meses de 7 días, lo mismo que Economy::YEAR_MIN. */
    public const YEAR_MIN = 120960;
    /** Días de juego para dar un parte (los del artículo 16 de la Ley de Contrato de Seguro). */
    public const CLAIM_DAYS = 7;

    public const THIRD_CENTS = 180000;
    public const FULL_RATE = 0.035;
    public const FULL_MIN_CENTS = ['truck' => 350000, 'bus' => 350000, 'trailer' => 60000];
    public const CARGO_CENTS = 60000;
    public const HIRED_CENTS = 30000;
    public const EXCESS = ['truck' => 60000, 'bus' => 60000, 'trailer' => 30000, 'cargo' => 30000, 'hired' => 5000];

    public const BONUS_MIN = 50;
    public const BONUS_MAX = 350;
    /** Recargo por multas e infracciones: un 1 % cada una hasta este tope. */
    public const SURCHARGE_MAX = 20;

    /** Lo que cuestan los daños a otros en un choque. */
    public const CRASH_CENTS = 120000;
    /** Sanción si paran al jugador con su camión sin seguro. */
    public const UNINSURED_FINE_CENTS = 150000;
    /** Dos avisos de choque con menos minutos entre ellos son el mismo. */
    private const SAME_CRASH_MIN = 10;

    /** El dueño de la mercancía reclama a partir de estos daños, por el valor de lo dañado y como mucho estas veces el flete. */
    public const CARGO_TOLERANCE = 0.03;
    public const CARGO_CENTS_KG = 100;
    public const CARGO_MAX_FREIGHTS = 2;

    private const PRODUCT_FOR = ['own' => ['full'], 'third' => ['full', 'third'], 'hired' => ['hired'], 'cargo' => ['cargo']];

    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger)
    {
    }

    // ------------------------------------------------------------------ cálculos

    /** Prima base de un año, sin el coeficiente del conductor. $value: valor actual del vehículo. */
    public static function base(string $product, string $kind = 'truck', int $value = 0): int
    {
        return match ($product) {
            'third' => self::THIRD_CENTS,
            'full' => max(self::FULL_MIN_CENTS[$kind], (int) round($value * self::FULL_RATE)),
            'cargo' => self::CARGO_CENTS,
            'hired' => self::HIRED_CENTS,
        };
    }

    /** Prima que se cobra, en v€ enteros. */
    public static function premium(int $base, int $bonus, int $surcharge): int
    {
        return (int) round($base * $bonus * (100 + $surcharge) / 1000000) * 100;
    }

    /**
     * Revisión anual del conductor. Sin partes, ×0,95; con cada parte, ×1,25 (el primero se perdona tras 3 años en el mínimo).
     * Dos años limpios borran cualquier recargo.
     *
     * @param array{bonus:int, clean_years:int, floor_years:int, claims:int, offences:int} $d
     */
    public static function review(array $d, bool $insured): array
    {
        $bonus = (int) $d['bonus'];
        if ($d['claims'] > 0) {
            $n = $d['floor_years'] >= 3 ? $d['claims'] - 1 : $d['claims'];
            for ($i = 0; $i < $n; $i++) {
                $bonus = min(self::BONUS_MAX, intdiv($bonus * 125, 100));
            }
            $d['clean_years'] = $d['floor_years'] = 0;
        } elseif ($insured) {
            $d['clean_years']++;
            $bonus = max(self::BONUS_MIN, intdiv($bonus * 95, 100));
            if ($d['clean_years'] >= 2) {
                $bonus = min(100, $bonus);
            }
            $d['floor_years'] = $bonus === self::BONUS_MIN ? $d['floor_years'] + 1 : 0;
        }
        return ['bonus' => $bonus, 'surcharge' => min(self::SURCHARGE_MAX, (int) $d['offences']), 'claims' => 0, 'offences' => 0] + $d;
    }

    /** Lo que reclama el dueño de la mercancía. */
    public static function goodsClaim(float $damage, int $massKg, int $freightCents): int
    {
        return $damage < self::CARGO_TOLERANCE ? 0
            : (int) min(self::CARGO_MAX_FREIGHTS * $freightCents, round(min(1.0, $damage) * $massKg * self::CARGO_CENTS_KG));
    }

    // ------------------------------------------------------------------ consultas

    /** Coeficiente y recargo del conductor; los de quien empieza si aún no ha tenido pólizas. */
    public function driver(int $playerId): array
    {
        $q = $this->db->prepare('SELECT * FROM insurance_drivers WHERE player_id = ?');
        $q->execute([$playerId]);
        return $q->fetch() ?: ['player_id' => $playerId, 'bonus' => 100, 'clean_years' => 0, 'floor_years' => 0, 'claims' => 0, 'offences' => 0, 'surcharge' => 0, 'review_min' => null];
    }

    /** Pólizas en vigor. */
    public function policies(int $playerId): array
    {
        $q = $this->db->prepare("SELECT * FROM insurance_policies WHERE player_id = ? AND status = 'active' ORDER BY vehicle_id IS NULL, vehicle_id, id");
        $q->execute([$playerId]);
        return $q->fetchAll();
    }

    public function claims(int $playerId, int $limit = 30): array
    {
        $q = $this->db->prepare("SELECT c.*, p.vehicle_label FROM insurance_claims c LEFT JOIN insurance_policies p ON p.id = c.policy_id
                                 WHERE c.player_id = ? ORDER BY c.status = 'open' DESC, c.id DESC LIMIT " . max(1, min(200, $limit)));
        $q->execute([$playerId]);
        return $q->fetchAll();
    }

    /** Lo que puede asegurar el jugador, con sus precios: cada vehículo suyo y las pólizas del conductor. */
    public function offers(int $playerId): array
    {
        $driver = $this->driver($playerId);
        $active = [];
        foreach ($this->policies($playerId) as $p) {
            $active[$p['vehicle_id'] === null ? $p['product'] : 'v' . $p['vehicle_id']] = $p;
        }
        $price = static fn (int $base): int => self::premium($base, (int) $driver['bonus'], (int) $driver['surcharge']);
        $q = $this->db->prepare("SELECT ve.*, m.name AS model_name, m.name_en AS model_name_en FROM vehicles ve
                                 LEFT JOIN vehicle_models m ON m.code = ve.model_code WHERE ve.owner_type = 'player' AND ve.owner_id = ? ORDER BY ve.kind, ve.id");
        $q->execute([$playerId]);
        $vehicles = $q->fetchAll();
        foreach ($vehicles as &$v) {
            $v['policy'] = $active['v' . $v['id']] ?? null;
            // El seguro obligatorio del camión vale también para el remolque que lleve
            $v['third'] = $v['kind'] === 'trailer' ? null : $price(self::base('third'));
            $v['full'] = $price(self::base('full', $v['kind'], self::value($v)));
            $v['excess'] = self::EXCESS[$v['kind']];
        }
        unset($v);
        $personal = [];
        foreach (['cargo', 'hired'] as $product) {
            $personal[$product] = ['policy' => $active[$product] ?? null, 'price' => $price(self::base($product)), 'excess' => self::EXCESS[$product]];
        }
        return ['vehicles' => $vehicles, 'personal' => $personal];
    }

    /** Camiones propios sin el seguro obligatorio. */
    public function uninsuredTrucks(int $playerId): int
    {
        $q = $this->db->prepare("SELECT COUNT(*) FROM vehicles v WHERE v.owner_type = 'player' AND v.owner_id = ? AND v.kind <> 'trailer'
                                 AND NOT EXISTS (SELECT 1 FROM insurance_policies p WHERE p.vehicle_id = v.id AND p.player_id = v.owner_id AND p.status = 'active')");
        $q->execute([$playerId]);
        return (int) $q->fetchColumn();
    }

    // ------------------------------------------------------------------ acciones del jugador

    /** Contrata un año. Pasar de terceros a todo riesgo descuenta lo que quede de la póliza anterior. */
    public function buy(int $playerId, string $product, ?int $vehicleId = null): int
    {
        if (!in_array($product, ['third', 'full', 'cargo', 'hired'], true)) {
            throw new GameError('err.ins_product');
        }
        return $this->tx(function () use ($playerId, $product, $vehicleId): int {
            $now = $this->lock($playerId);
            $this->run($playerId, $now);
            $vehicle = null;
            if (in_array($product, ['third', 'full'], true)) {
                $vehicle = $this->ownVehicle($playerId, (int) $vehicleId) ?? throw new GameError('err.vehicle_not_yours');
                if ($product === 'third' && $vehicle['kind'] === 'trailer') {
                    throw new GameError('err.ins_product');
                }
            }
            $current = $this->active($playerId, $vehicle ? ['third', 'full'] : [$product], $vehicle ? (int) $vehicle['id'] : null);
            if ($current && !($current['product'] === 'third' && $product === 'full')) {
                throw new GameError('err.ins_active');
            }
            $this->db->prepare('INSERT IGNORE INTO insurance_drivers (player_id, review_min) VALUES (?, ?)')->execute([$playerId, $now + self::YEAR_MIN]);
            if ($current) {
                $this->cancel($current, $now);
            }
            $premium = $this->price($playerId, $product, $vehicle);
            $label = $vehicle ? mb_substr($vehicle['model'] . ' (' . $vehicle['plate'] . ')', 0, 120) : '';
            $cash = $this->ledger->account('player', $playerId, 'cash');
            if ($this->ledger->balanceForUpdate($cash) < $premium) {
                throw new GameError('err.no_money');
            }
            $this->db->prepare('INSERT INTO insurance_policies (player_id, product, vehicle_id, vehicle_label, premium_cents, starts_min, ends_min) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$playerId, $product, $vehicle['id'] ?? null, $label, $premium, $now, $now + self::YEAR_MIN]);
            $id = (int) $this->db->lastInsertId();
            $this->money($playerId, -$premium, 'insurance_premium', $product, $label, $id, $now);
            return $id;
        });
    }

    public function setAutoRenew(int $playerId, int $policyId, bool $on): void
    {
        $this->db->prepare("UPDATE insurance_policies SET auto_renew = ? WHERE id = ? AND player_id = ? AND status = 'active'")
            ->execute([(int) $on, $policyId, $playerId]);
    }

    /** Da el parte (cobra la indemnización y cuenta para la renovación) o lo deja pasar. Devuelve lo cobrado. */
    public function decide(int $playerId, int $claimId, bool $file): int
    {
        return $this->tx(function () use ($playerId, $claimId, $file): int {
            $now = $this->lock($playerId);
            $this->run($playerId, $now);
            $q = $this->db->prepare("SELECT c.*, p.product, p.vehicle_label FROM insurance_claims c JOIN insurance_policies p ON p.id = c.policy_id
                                     WHERE c.id = ? AND c.player_id = ? AND c.status = 'open'");
            $q->execute([$claimId, $playerId]);
            $c = $q->fetch() ?: throw new GameError('err.ins_claim');
            $this->db->prepare('UPDATE insurance_claims SET status = ? WHERE id = ?')->execute([$file ? 'paid' : 'waived', $claimId]);
            if (!$file) {
                return 0;
            }
            $this->db->prepare('UPDATE insurance_drivers SET claims = claims + 1 WHERE player_id = ?')->execute([$playerId]);
            $this->money($playerId, (int) $c['payout_cents'], 'insurance_payout', $c['product'], $c['vehicle_label'], $claimId, $now);
            return (int) $c['payout_cents'];
        });
    }

    // ------------------------------------------------------------------ lo que pasa en los viajes

    /** Multa o infracción del tacógrafo: cuenta para el recargo del año siguiente. Los choques van por su lado. */
    public function offence(int $playerId): void
    {
        $this->db->prepare('UPDATE insurance_drivers SET offences = LEAST(offences + 1, 60000) WHERE player_id = ?')->execute([$playerId]);
    }

    /** Golpes de un viaje en un vehículo, ya cobrados o por reparar. $repairCents no incluye el desgaste normal. */
    public function vehicleDamage(int $playerId, ?int $vehicleId, bool $owned, int $repairCents, ?int $tripId): void
    {
        $this->open($playerId, $owned ? 'own' : 'hired', $vehicleId, $tripId, $repairCents);
    }

    /**
     * Cierra el viaje para los seguros: choques contra otros vehículos y, si iba con su camión sin seguro, la sanción.
     * Con un camión del sistema o alquilado responde el seguro de su dueño.
     */
    public function closeTrip(int $playerId, int $tripId, ?int $truckId): void
    {
        if ($truckId === null) {
            return;
        }
        $this->tx(function () use ($playerId, $tripId, $truckId): void {
            $now = $this->lock($playerId);
            $this->run($playerId, $now);
            if (!$this->ownVehicle($playerId, $truckId)) {
                return;
            }
            $q = $this->db->prepare("SELECT game_time_min, JSON_UNQUOTE(JSON_EXTRACT(payload, '$.\"fine.offence\"')) = 'crash' AS crash
                                     FROM telemetry_events WHERE trip_id = ? AND event_type = 'fine' ORDER BY game_time_min, id");
            $q->execute([$tripId]);
            $fines = $q->fetchAll();
            $crashes = 0;
            $last = null;
            foreach ($fines as $f) {
                if ($f['crash']) {
                    $crashes += $last === null || $f['game_time_min'] - $last >= self::SAME_CRASH_MIN ? 1 : 0;
                    $last = (int) $f['game_time_min'];
                }
            }
            $policy = $this->active($playerId, self::PRODUCT_FOR['third'], $truckId);
            for ($i = 0; $i < $crashes; $i++) {
                $this->insertClaim($playerId, 'third', $policy ? 'paid' : 'uninsured', $policy['id'] ?? null, $truckId, $tripId, self::CRASH_CENTS, 0, $policy ? self::CRASH_CENTS : 0, $now);
            }
            if ($policy && $crashes) {
                $this->db->prepare('UPDATE insurance_drivers SET claims = claims + ? WHERE player_id = ?')->execute([$crashes, $playerId]);
            }
            if (!$policy && $crashes) {
                $this->money($playerId, -$crashes * self::CRASH_CENTS, 'insurance_third', 'third', '', $tripId, $now);
            }
            if (!$policy && $fines) {
                $this->money($playerId, -self::UNINSURED_FINE_CENTS, 'insurance_fine', 'third', '', $tripId, $now);
            }
        });
    }

    /**
     * Carga dañada en un trabajo de la bolsa. Al asalariado lo cubre su empresa: solo se reclama a quien lleva camión propio o alquilado.
     */
    public function cargoDamage(int $playerId, int $tripId, ?int $truckId, float $damage, array $job): void
    {
        $goods = self::goodsClaim($damage, (int) $job['mass_kg'], (int) $job['reward_cents']);
        if ($truckId === null || $goods === 0) {
            return;
        }
        $this->tx(function () use ($playerId, $tripId, $goods): void {
            $now = $this->lock($playerId);
            $this->money($playerId, -$goods, 'insurance_goods', 'cargo', '', $tripId, $now);
            $this->open($playerId, 'cargo', null, $tripId, $goods);
        });
    }

    // ------------------------------------------------------------------ paso del tiempo

    /**
     * Pone los seguros al día con el reloj del jugador: revisiones anuales, renovaciones, pólizas de vehículos que ya no son suyos y
     * partes que nadie dio a tiempo. Se llama al abrir el panel y antes de cada operación, así que no hace falta una tarea programada.
     */
    public function tick(int $playerId): void
    {
        $q = $this->db->prepare(
            "SELECT EXISTS (SELECT 1 FROM insurance_drivers d JOIN players p ON p.id = d.player_id WHERE p.id = ? AND d.review_min <= p.game_time_min)
                 OR EXISTS (SELECT 1 FROM insurance_policies i JOIN players p ON p.id = i.player_id LEFT JOIN vehicles v ON v.id = i.vehicle_id
                            WHERE i.player_id = ? AND i.status = 'active' AND (i.ends_min <= p.game_time_min
                              OR (i.vehicle_id IS NOT NULL AND NOT (v.owner_type <=> 'player' AND v.owner_id <=> i.player_id))))
                 OR EXISTS (SELECT 1 FROM insurance_claims c JOIN players p ON p.id = c.player_id
                            WHERE c.player_id = ? AND c.status = 'open' AND c.game_time_min + ? <= p.game_time_min)"
        );
        $q->execute([$playerId, $playerId, $playerId, self::CLAIM_DAYS * 1440]);
        if ($q->fetchColumn()) {
            $this->tx(fn () => $this->run($playerId, $this->lock($playerId)));
        }
    }

    private function run(int $playerId, int $now): void
    {
        $this->db->prepare("UPDATE insurance_claims SET status = 'waived' WHERE player_id = ? AND status = 'open' AND game_time_min + ? <= ?")
            ->execute([$playerId, self::CLAIM_DAYS * 1440, $now]);
        foreach ($this->policies($playerId) as $p) {
            if ($p['vehicle_id'] !== null && !$this->ownVehicle($playerId, (int) $p['vehicle_id'])) {
                $this->cancel($p, $now);
            }
        }
        $driver = $this->driver($playerId);
        while ($driver['review_min'] !== null) {
            $due = array_filter($this->policies($playerId), static fn (array $p) => $p['ends_min'] <= $now);
            usort($due, static fn (array $a, array $b) => $a['ends_min'] <=> $b['ends_min']);
            $next = $due[0] ?? null;
            if ($driver['review_min'] <= $now && (!$next || $driver['review_min'] <= $next['ends_min'])) {
                $driver = self::review($driver, $this->policies($playerId) !== []);
                $driver['review_min'] += self::YEAR_MIN;
                $this->db->prepare('UPDATE insurance_drivers SET bonus = ?, clean_years = ?, floor_years = ?, claims = 0, offences = 0, surcharge = ?, review_min = ? WHERE player_id = ?')
                    ->execute([$driver['bonus'], $driver['clean_years'], $driver['floor_years'], $driver['surcharge'], $driver['review_min'], $playerId]);
            } elseif ($next) {
                $this->renew($next);
            } else {
                return;
            }
        }
    }

    /** Renueva un año al vencer con el coeficiente y el valor de ese día; si no hay dinero o no se quiere, la póliza termina. */
    private function renew(array $p): void
    {
        $id = (int) $p['player_id'];
        $premium = $this->price($id, $p['product'], $p['vehicle_id'] === null ? null : $this->ownVehicle($id, (int) $p['vehicle_id']));
        if (!$p['auto_renew'] || $this->ledger->balanceForUpdate($this->ledger->account('player', $id, 'cash')) < $premium) {
            $this->db->prepare("UPDATE insurance_policies SET status = 'expired' WHERE id = ?")->execute([$p['id']]);
            return;
        }
        $this->db->prepare('UPDATE insurance_policies SET premium_cents = ?, starts_min = ends_min, ends_min = ends_min + ?, renewals = renewals + 1 WHERE id = ?')
            ->execute([$premium, self::YEAR_MIN, $p['id']]);
        $this->money($id, -$premium, 'insurance_premium', $p['product'], $p['vehicle_label'], (int) $p['id'], (int) $p['ends_min']);
    }

    /** Termina una póliza antes de tiempo y devuelve la prima no consumida, salvo que ya se haya usado este año. */
    private function cancel(array $p, int $now): void
    {
        $this->db->prepare("UPDATE insurance_policies SET status = 'cancelled' WHERE id = ?")->execute([$p['id']]);
        $q = $this->db->prepare("SELECT COUNT(*) FROM insurance_claims WHERE policy_id = ? AND status IN ('paid','open') AND game_time_min >= ?");
        $q->execute([$p['id'], $p['starts_min']]);
        $refund = intdiv((int) $p['premium_cents'] * max(0, (int) $p['ends_min'] - $now), self::YEAR_MIN);
        if ($refund > 0 && (int) $q->fetchColumn() === 0) {
            $this->money((int) $p['player_id'], $refund, 'insurance_refund', $p['product'], $p['vehicle_label'], (int) $p['id'], $now);
        }
    }

    // ------------------------------------------------------------------ interno

    /** Apunta un daño. Con póliza y por encima de la franquicia queda abierto para que el jugador decida si da el parte. */
    private function open(int $playerId, string $kind, ?int $vehicleId, ?int $tripId, int $loss): void
    {
        if ($loss <= 0) {
            return;
        }
        $this->tx(function () use ($playerId, $kind, $vehicleId, $tripId, $loss): void {
            $now = $this->lock($playerId);
            $this->run($playerId, $now);
            $policy = $this->active($playerId, self::PRODUCT_FOR[$kind], $kind === 'own' ? $vehicleId : null);
            $excess = 0;
            if ($policy) {
                $type = $kind === 'own' ? $this->ownVehicle($playerId, (int) $vehicleId)['kind'] : $kind;
                $excess = self::EXCESS[$type];
            }
            $payout = $policy ? max(0, $loss - $excess) : 0;
            $this->insertClaim($playerId, $kind, !$policy ? 'uninsured' : ($payout > 0 ? 'open' : 'small'), $policy['id'] ?? null, $vehicleId, $tripId, $loss, $excess, $payout, $now);
        });
    }

    private function insertClaim(int $playerId, string $kind, string $status, int|string|null $policyId, ?int $vehicleId, ?int $tripId, int $loss, int $excess, int $payout, int $now): void
    {
        $this->db->prepare('INSERT INTO insurance_claims (player_id, kind, status, policy_id, vehicle_id, trip_id, loss_cents, excess_cents, payout_cents, game_time_min) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$playerId, $kind, $status, $policyId, $vehicleId, $tripId, $loss, $excess, $payout, $now]);
    }

    /** Póliza en vigor de alguno de esos productos. */
    private function active(int $playerId, array $products, ?int $vehicleId): ?array
    {
        $q = $this->db->prepare("SELECT * FROM insurance_policies WHERE player_id = ? AND vehicle_id <=> ? AND status = 'active' AND product IN ("
            . implode(', ', array_fill(0, count($products), '?')) . ') LIMIT 1');
        $q->execute([$playerId, $vehicleId, ...$products]);
        return $q->fetch() ?: null;
    }

    private function price(int $playerId, string $product, ?array $vehicle): int
    {
        $d = $this->driver($playerId);
        return self::premium(self::base($product, $vehicle['kind'] ?? 'truck', $vehicle ? self::value($vehicle) : 0), (int) $d['bonus'], (int) $d['surcharge']);
    }

    /** Valor actual, el mismo que paga el concesionario. */
    private static function value(array $v): int
    {
        return VehicleMarket::dealerOffer((int) $v['new_value_cents'], (int) $v['odometer_km'], VehicleMarket::wear($v));
    }

    private function ownVehicle(int $playerId, int $vehicleId): ?array
    {
        $q = $this->db->prepare("SELECT * FROM vehicles WHERE id = ? AND owner_type = 'player' AND owner_id = ?");
        $q->execute([$vehicleId, $playerId]);
        return $q->fetch() ?: null;
    }

    /** Movimiento en la cuenta del jugador contra la aseguradora. El concepto guarda el producto y el vehículo. */
    private function money(int $playerId, int $cents, string $type, string $product, string $label, int $ref, int $now): void
    {
        $this->ledger->post(rtrim("Seguro {$product} · {$label}", ' ·'), [$this->ledger->account('player', $playerId, 'cash') => $cents,
            $this->ledger->account('system', null, 'insurance') => -$cents], $type, $ref, $now);
    }

    /** Bloquea al jugador y devuelve su reloj, para que dos peticiones a la vez no renueven dos veces. */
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
