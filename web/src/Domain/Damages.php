<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Golpes de un viaje, al terminarlo. Los del vehículo propio se quedan en él hasta pasar por el taller; los de un vehículo ajeno se
 * descuentan del pago a favor de su dueño, sea el sistema u otro jugador. El desgaste normal de los kilómetros no se descuenta.
 */
final class Damages
{
    /** Lo más que se puede descontar, sobre el pago del trabajo. */
    public const CAP = Economy::DAMAGE_CAP;

    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger)
    {
    }

    /**
     * Se llama una vez por viaje terminado, dentro de la transacción que lo cierra.
     *
     * @param int $payCents lo cobrado por el trabajo; 0 si no se cobró nada
     * @return int céntimos descontados
     */
    public function settle(int $playerId, int $tripId, int $payCents, int $gameTime): int
    {
        $q = $this->db->prepare('SELECT * FROM trips WHERE id = ?');
        $q->execute([$tripId]);
        $trip = $q->fetch();
        $left = (int) floor(max(0, $payCents) * self::CAP);
        $workshop = new Workshop($this->db, $this->ledger);
        $state = new VehicleState($this->db);
        $total = 0;
        foreach (['truck', 'trailer'] as $kind) {
            $vehicle = null;
            if ($trip[$kind . '_vehicle_id'] !== null) {
                $q = $this->db->prepare('SELECT * FROM vehicles WHERE id = ?');
                $q->execute([$trip[$kind . '_vehicle_id']]);
                $vehicle = $q->fetch() ?: null;
            }
            $hits = $this->hits($tripId, $kind);
            $cost = Workshop::repairCost($workshop->prices($kind, $vehicle ? (int) $vehicle['id'] : null), $hits);
            $owned = $vehicle !== null && $vehicle['owner_type'] === 'player' && (int) $vehicle['owner_id'] === $playerId;
            if (!$owned) {
                $cost = min($cost, $left);
                $left -= $cost;
                $total += $cost;
                if ($cost > 0) {
                    $this->charge($playerId, $kind, $vehicle, $cost, $tripId, $gameTime);
                }
            }
            (new Insurance($this->db, $this->ledger))->vehicleDamage($playerId, $vehicle ? (int) $vehicle['id'] : null, $owned, $cost, $tripId);
            if ($vehicle && $vehicle['owner_type'] === 'dealer') {
                // El sistema repara y revisa los suyos a cada vuelta
                $state->repair((int) $vehicle['id'], VehicleState::parts($vehicle));
                if (VehicleState::serviceIn($vehicle) < 0) {
                    $state->service((int) $vehicle['id']);
                }
            }
        }
        $this->db->prepare('UPDATE trips SET damage_charge_cents = ? WHERE id = ?')->execute([$total, $tripId]);
        return $total;
    }

    /** Lo que han subido las piezas por los golpes del viaje. @return array<string, float> */
    private function hits(int $tripId, string $kind): array
    {
        $q = $this->db->prepare('SELECT payload FROM telemetry_events WHERE trip_id = ? AND event_type = ?');
        $q->execute([$tripId, $kind . '_damage']);
        $hits = array_fill_keys(VehicleState::PARTS[$kind], 0.0);
        foreach ($q->fetchAll(\PDO::FETCH_COLUMN) as $payload) {
            foreach ((array) (json_decode($payload, true)['parts'] ?? []) as $part => $rise) {
                if (isset($hits[$part]) && is_numeric($rise)) {
                    $hits[$part] = min(1.0, $hits[$part] + $rise);
                }
            }
        }
        return $hits;
    }

    private function charge(int $playerId, string $kind, ?array $vehicle, int $cents, int $tripId, int $gameTime): void
    {
        $to = $vehicle && $vehicle['owner_type'] !== 'dealer'
            ? $this->ledger->account($vehicle['owner_type'], (int) $vehicle['owner_id'], 'cash')
            : $this->ledger->account('system', null, 'workshop');
        $this->ledger->post($vehicle ? "{$vehicle['model']} ({$vehicle['plate']})" : ($kind === 'truck' ? 'camión de la empresa' : 'remolque de la empresa'),
            [(new Wallets($this->db, $this->ledger))->business($playerId)['account'] => -$cents, $to => $cents], $vehicle ? 'vehicle_damage' : "vehicle_damage_{$kind}", $vehicle ? (int) $vehicle['id'] : $tripId, $gameTime);
        if ($vehicle) {
            (new VehicleState($this->db))->log((int) $vehicle['id'], 'charge', [], $cents, $playerId, $tripId, $gameTime);
        }
    }
}
