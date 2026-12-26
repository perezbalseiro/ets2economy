<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Taller: reparar, cambiar piezas gastadas por otras iguales y pasar revisiones. Los precios salen de las piezas que lleva montadas
 * cada vehículo. Cambiar a una pieza distinta es cosa de la tienda de mejoras.
 */
final class Workshop
{
    /** Reparar una pieza destrozada del todo cuesta esta parte de su precio. */
    public const REPAIR_FACTOR = Economy::REPAIR_FACTOR;
    /** Mano de obra al cambiar una pieza. Los neumáticos la llevan en el precio. */
    public const LABOUR = 0.10;
    /** Precio de la revisión, sobre el de motor y caja (o el chasis de un remolque). */
    public const SERVICE_FACTOR = ['truck' => 0.025, 'trailer' => 0.015];
    /** Desgaste a partir del cual se deja cambiar los neumáticos o una pieza. */
    public const MIN_WEAR = 0.01;
    /** Precio en céntimos de las piezas de un vehículo del sistema, o de las que el catálogo no tiene. */
    public const REFERENCE = [
        'truck' => ['engine' => 1200000, 'transmission' => 1050000, 'cabin' => 1944000, 'chassis' => 2616000, 'wheels' => 507000],
        'trailer' => ['body' => 1800000, 'chassis' => 1800000, 'wheels' => 390000],
    ];

    private VehicleState $state;

    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger)
    {
        $this->state = new VehicleState($db);
    }

    // ------------------------------------------------------------------ Precios

    /** Precio en céntimos de cada pieza montada; sin vehículo, los de referencia. @return array<string, int> */
    public function prices(string $kind, ?int $vehicleId): array
    {
        $kind = $kind === 'trailer' ? 'trailer' : 'truck';
        $prices = array_fill_keys(VehicleState::PARTS[$kind], 0);
        if ($vehicleId !== null) {
            $q = $this->db->prepare('SELECT ip.slot, p.price_cents FROM vehicle_installed_parts ip JOIN vehicle_parts p ON p.id = ip.part_id WHERE ip.vehicle_id = ?');
            $q->execute([$vehicleId]);
            foreach ($q->fetchAll() as $r) {
                $part = str_ends_with($r['slot'], '_tire') ? 'wheels' : $r['slot'];
                if (isset($prices[$part])) {
                    $prices[$part] += (int) $r['price_cents'];
                }
            }
        }
        foreach ($prices as $part => $price) {
            $prices[$part] = $price ?: self::REFERENCE[$kind][$part];
        }
        return $prices;
    }

    /**
     * Lo que cuesta arreglar un desgaste: las piezas se reparan y los neumáticos se pagan en proporción a lo gastado.
     *
     * @param array<string, int> $prices ver prices()
     * @param array<string, float> $wear parte gastada de cada pieza, de 0 a 1
     */
    public static function repairCost(array $prices, array $wear): int
    {
        $cents = 0.0;
        foreach ($wear as $part => $w) {
            $cents += ($prices[$part] ?? 0) * $w * ($part === 'wheels' ? 1 : self::REPAIR_FACTOR);
        }
        return (int) round($cents / 100) * 100;
    }

    /**
     * Presupuesto de un vehículo.
     *
     * @return array{parts:array<string, array{wear:float, unfixable:float, repair:int, renew:int}>, repair:int, service:int, service_in:int}
     *         importes en céntimos; repair es arreglar todo lo reparable
     */
    public function quote(array $vehicle): array
    {
        $kind = $vehicle['kind'] === 'trailer' ? 'trailer' : 'truck';
        $prices = $this->prices($kind, (int) $vehicle['id']);
        $parts = [];
        foreach (VehicleState::wear($vehicle) as $part => $w) {
            $parts[$part] = $w + [
                'repair' => $part === 'wheels' ? 0 : self::repairCost($prices, [$part => max(0.0, $w['wear'] - $w['unfixable'])]),
                'renew' => (int) round($prices[$part] * ($part === 'wheels' ? 1 : 1 + self::LABOUR) / 100) * 100,
            ];
        }
        return [
            'parts' => $parts,
            'repair' => array_sum(array_column($parts, 'repair')),
            'service' => (int) round(($kind === 'truck' ? $prices['engine'] + $prices['transmission'] : $prices['chassis']) * self::SERVICE_FACTOR[$kind] / 100) * 100,
            'service_in' => VehicleState::serviceIn($vehicle),
        ];
    }

    // ------------------------------------------------------------------ Trabajos

    /** Repara una pieza o, sin decir cuál, todas. Devuelve lo cobrado. @throws GameError */
    public function repair(array $player, int $vehicleId, ?string $part = null): int
    {
        return $this->job($player, $vehicleId, 'repair', function (array $quote) use ($vehicleId, $part): array {
            $parts = array_filter($quote['parts'], static fn (array $p, string $name) => $p['repair'] > 0 && ($part === null || $part === $name), ARRAY_FILTER_USE_BOTH);
            if (!$parts) {
                throw new GameError('err.workshop_nothing');
            }
            $this->state->repair($vehicleId, array_keys($parts));
            return [array_sum(array_column($parts, 'repair')), ['parts' => array_map(static fn (array $p) => round($p['wear'] - $p['unfixable'], 5), $parts)]];
        });
    }

    /** Cambia una pieza gastada por otra igual. Devuelve lo cobrado. @throws GameError */
    public function renew(array $player, int $vehicleId, string $part): int
    {
        return $this->job($player, $vehicleId, 'renew', function (array $quote) use ($vehicleId, $part): array {
            $p = $quote['parts'][$part] ?? throw new GameError('err.part_unknown');
            if ($p['wear'] < self::MIN_WEAR) {
                throw new GameError('err.workshop_nothing');
            }
            $this->state->renew($vehicleId, $part);
            return [$p['renew'], ['parts' => [$part => round($p['wear'], 5)]]];
        });
    }

    /** Revisión: aceite, filtros y frenos. Devuelve lo cobrado. @throws GameError */
    public function service(array $player, int $vehicleId): int
    {
        return $this->job($player, $vehicleId, 'service', function (array $quote) use ($vehicleId): array {
            if ($quote['service_in'] >= VehicleState::SERVICE_KM) {
                throw new GameError('err.workshop_nothing');
            }
            $this->state->service($vehicleId);
            return [$quote['service'], []];
        });
    }

    /**
     * Cobra un trabajo del taller al jugador y lo apunta en el historial. Vale para el dueño y para quien lo tiene alquilado.
     *
     * @param callable(array):array{0:int, 1:array} $do recibe el presupuesto, cambia el estado y devuelve [importe, datos del historial]
     */
    private function job(array $player, int $vehicleId, string $kind, callable $do): int
    {
        $own = !$this->db->inTransaction();
        if ($own) {
            $this->db->beginTransaction();
        }
        try {
            $q = $this->db->prepare("SELECT * FROM vehicles WHERE id = ? AND ((owner_type = 'player' AND owner_id = ?) OR renter_player_id = ?) FOR UPDATE");
            $q->execute([$vehicleId, $player['id'], $player['id']]);
            $vehicle = $q->fetch() ?: throw new GameError('err.vehicle_not_yours');
            $cash = $this->ledger->account('player', (int) $player['id'], 'cash');
            $balance = $this->ledger->balanceForUpdate($cash);
            [$cents, $data] = $do($this->quote($vehicle));
            if ($balance < $cents) {
                throw new GameError('err.no_money');
            }
            $this->ledger->post("{$vehicle['model']} ({$vehicle['plate']})", [$cash => -$cents, $this->ledger->account('system', null, 'workshop') => $cents],
                'vehicle_' . $kind, $vehicleId, (int) $player['game_time_min']);
            $this->state->log($vehicleId, $kind, $data, $cents, (int) $player['id'], null, (int) $player['game_time_min']);
            if ($own) {
                $this->db->commit();
            }
            return $cents;
        } catch (\Throwable $e) {
            if ($own) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
