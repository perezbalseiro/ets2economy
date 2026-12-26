<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

use Ets2Economy\Game\TruckParts;

/** El camión que el jugador conduce en la web, tal como hay que escribirlo en su partida de ETS2. */
final class GameTruck
{
    private readonly VehicleState $state;

    public function __construct(private readonly \PDO $db)
    {
        $this->state = new VehicleState($db);
    }

    /**
     * @return ?array datos para Game\OwnedVehicles::apply(), con 'id'; null si conduce el de la empresa del trabajo o le falta el
     *         DLC del camión: la partida no se podría cargar
     */
    public function forGame(int $playerId): ?array
    {
        $v = $this->row($playerId);
        if ($v === null) {
            return null;
        }
        $players = new Players($this->db);
        $q = $this->db->prepare('SELECT dlc FROM vehicle_models WHERE code = ?');
        $q->execute([$v['model_code']]);
        if (!TruckParts::known((string) $v['model_code']) || !$players->canUseDlc($playerId, $q->fetchColumn() ?: null)) {
            return null;
        }
        $parts = [];
        foreach ($this->parts((int) $v['id']) as $p) {
            // Un usado puede llevar piezas de un DLC que el comprador no tiene: en su partida van las de serie
            if ($players->canUseDlc($playerId, $p['dlc'])) {
                $parts[$p['code']] = $p['unit'];
            }
        }
        return ['id' => (int) $v['id'], 'model' => (string) $v['model_code'], 'plate' => (string) $v['plate'], 'odometer_km' => (int) $v['odometer_km'],
            'wear' => $v['wear'], 'parts' => $parts, 'paint_color' => $v['paint_color'] ?? null];
    }

    /**
     * Cambia cuando hay que volver a cargar la partida: otro camión, otras piezas o una reparación. El desgaste no cuenta, porque
     * sube con cada muestra del viaje y el juego ya lo tiene.
     */
    public function fingerprint(int $playerId): ?array
    {
        $v = $this->row($playerId);
        if ($v === null) {
            return null;
        }
        $log = $this->db->prepare("SELECT MAX(id) FROM vehicle_log WHERE vehicle_id = ? AND kind IN ('repair', 'renew', 'upgrade')");
        $log->execute([$v['id']]);
        return [(int) $v['id'], $v['plate'], (int) $log->fetchColumn(), $v['paint_color'] ?? null, array_column($this->parts((int) $v['id']), 'id')];
    }

    private function row(int $playerId): ?array
    {
        $v = $this->state->active($playerId, 'truck');
        return $v === null ? null : $v + ['wear' => VehicleState::wear($v)];
    }

    private function parts(int $vehicleId): array
    {
        $q = $this->db->prepare('SELECT p.id, p.code, p.unit, p.dlc FROM vehicle_installed_parts ip JOIN vehicle_parts p ON p.id = ip.part_id
                                 WHERE ip.vehicle_id = ? ORDER BY ip.slot');
        $q->execute([$vehicleId]);
        return $q->fetchAll();
    }
}
