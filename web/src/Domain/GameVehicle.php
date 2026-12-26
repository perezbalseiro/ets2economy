<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

use Ets2Economy\Game\TrailerParts;
use Ets2Economy\Game\TruckParts;

/** El camión y el remolque que el jugador conduce en la web, tal como hay que escribirlos en su partida de ETS2. */
final class GameVehicle
{
    private readonly VehicleState $state;

    public function __construct(private readonly \PDO $db)
    {
        $this->state = new VehicleState($db);
    }

    /**
     * @param string $kind truck o trailer
     * @return ?array datos para Game\OwnedVehicles::apply(), con 'id'; null si lleva el de la empresa del trabajo o le falta el DLC del
     *         vehículo: la partida no se podría cargar
     */
    public function forGame(int $playerId, string $kind): ?array
    {
        $v = $this->row($playerId, $kind);
        if ($v === null) {
            return null;
        }
        $players = new Players($this->db);
        $q = $this->db->prepare('SELECT dlc FROM vehicle_models WHERE code = ?');
        $q->execute([$v['model_code']]);
        $known = $kind === 'truck' ? TruckParts::known((string) $v['model_code']) : TrailerParts::known((string) $v['model_code']);
        if (!$known || !$players->canUseDlc($playerId, $q->fetchColumn() ?: null)) {
            return null;
        }
        $parts = [];
        foreach ($this->parts((int) $v['id']) as $p) {
            // Un usado puede llevar piezas de un DLC que el comprador no tiene: en su partida van las de serie
            $parts[$p['code']] = ['unit' => $p['unit'], 'suitable' => PartFit::wanted($p), 'usable' => $players->canUseDlc($playerId, $p['dlc'])];
        }
        return ['id' => (int) $v['id'], 'model' => (string) $v['model_code'], 'plate' => (string) $v['plate'], 'odometer_km' => (int) $v['odometer_km'],
            'wear' => $v['wear'], 'parts' => $parts, 'paint_color' => $v['paint_color']];
    }

    /**
     * Cambia cuando hay que volver a cargar la partida: otro vehículo, otras piezas o una reparación. El desgaste no cuenta, porque
     * sube con cada muestra del viaje y el juego ya lo tiene.
     */
    public function fingerprint(int $playerId, string $kind): ?array
    {
        $v = $this->row($playerId, $kind);
        if ($v === null) {
            return null;
        }
        $log = $this->db->prepare("SELECT MAX(id) FROM vehicle_log WHERE vehicle_id = ? AND kind IN ('repair', 'renew', 'upgrade')");
        $log->execute([$v['id']]);
        return [(int) $v['id'], $v['plate'], (int) $log->fetchColumn(), $v['paint_color'], array_column($this->parts((int) $v['id']), 'id')];
    }

    private function row(int $playerId, string $kind): ?array
    {
        $v = $this->state->active($playerId, $kind);
        return $v === null ? null : $v + ['wear' => VehicleState::wear($v)];
    }

    private function parts(int $vehicleId): array
    {
        $q = $this->db->prepare('SELECT p.id, p.code, p.unit, p.dlc, p.suitable_for FROM vehicle_installed_parts ip JOIN vehicle_parts p ON p.id = ip.part_id
                                 WHERE ip.vehicle_id = ? ORDER BY ip.slot');
        $q->execute([$vehicleId]);
        return $q->fetchAll();
    }
}
