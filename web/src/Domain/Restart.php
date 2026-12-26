<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Reinicio de la cuenta: el jugador vuelve al estado de recién registrado (fondos iniciales, permiso C + CAP, sin propiedades)
 * y conserva lo que no es de la partida: acceso, foto, DLC detectados y tokens del programa de Windows.
 */
final class Restart
{
    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger)
    {
    }

    /** @throws GameError */
    public function run(int $playerId, string $city, int $startingCash): void
    {
        (new Players($this->db))->checkResidence($city);
        $this->db->beginTransaction();
        try {
            $career = (int) $this->column('SELECT career FROM players WHERE id = ? FOR UPDATE', $playerId)[0];
            foreach ($this->column('SELECT id FROM companies WHERE owner_player_id = ? FOR UPDATE', $playerId) as $company) {
                $this->deleteCompany((int) $company);
            }
            (new Banking($this->db, $this->ledger))->forget('player', $playerId);
            (new Garages($this->db, $this->ledger))->surrender($playerId);
            foreach (['insurance_claims', 'insurance_policies', 'insurance_drivers'] as $table) {
                $this->exec("DELETE FROM {$table} WHERE player_id = ?", $playerId);
            }
            $this->deleteVehicles('player', $playerId);
            $this->closeAccounts('player', $playerId);
            // El historial contable se conserva cuadrado en las cuentas antiguas; la nueva carrera abre las suyas
            $this->exec("UPDATE ledger_accounts SET kind = CONCAT(LEFT(kind, 18), '_c', ?) WHERE owner_type = 'player' AND owner_id = ? AND kind NOT REGEXP '_c[0-9]+$'",
                $career, $playerId);

            // El trabajo en curso vuelve a la bolsa; los entregados siguen contando en las estadísticas, sin conductor
            $this->exec("UPDATE job_legs l JOIN jobs j ON j.id = l.job_id SET l.driver_player_id = NULL, l.started_game_time_min = NULL
                         WHERE j.assigned_player_id = ? AND j.status IN ('assigned','in_progress')", $playerId);
            $this->exec("UPDATE jobs SET status = 'open', assigned_player_id = NULL, deadline_game_time_min = 0
                         WHERE assigned_player_id = ? AND status IN ('assigned','in_progress')", $playerId);
            $this->exec('UPDATE jobs SET assigned_player_id = NULL WHERE assigned_player_id = ?', $playerId);
            $this->exec('UPDATE job_legs SET driver_player_id = NULL WHERE driver_player_id = ?', $playerId);

            foreach (['player_trips', 'player_licenses', 'telemetry_events', 'trips', 'player_live', 'game_profiles'] as $table) {
                $this->exec("DELETE FROM {$table} WHERE player_id = ?", $playerId);
            }
            (new Rentals($this->db, $this->ledger))->endAllOf($playerId);
            $this->exec("UPDATE players SET residence_city = ?, current_city = ?, stage = 'employee', reputation = 0, game_time_min = 0,
                         driven_km = 0, deliveries = 0, active_truck_id = NULL, active_trailer_id = NULL, career = career + 1 WHERE id = ?", $city, $city, $playerId);
            (new Players($this->db))->grantStart($playerId, $startingCash);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    private function deleteCompany(int $id): void
    {
        (new Banking($this->db, $this->ledger))->forget('company', $id);
        $this->deleteVehicles('company', $id);
        $this->closeAccounts('company', $id);
        $this->exec("UPDATE jobs SET status = 'cancelled' WHERE issuer_type = 'company' AND issuer_id = ? AND status = 'open'", $id);
        $this->exec('DELETE FROM garages WHERE owner_company_id = ?', $id);
        $this->exec('DELETE FROM companies WHERE id = ?', $id);
    }

    /** Los que ya vendió son de su comprador y no se tocan. Los que tiene alquilados otro jugador pasan al concesionario. */
    private function deleteVehicles(string $ownerType, int $ownerId): void
    {
        foreach ($this->column('SELECT id FROM vehicles WHERE owner_type = ? AND owner_id = ? FOR UPDATE', $ownerType, $ownerId) as $id) {
            $this->exec("UPDATE vehicles SET owner_type = 'dealer', owner_id = NULL WHERE id = ? AND renter_player_id IS NOT NULL", $id);
            if ((new Rentals($this->db, $this->ledger))->repossessed((int) $id)) {
                continue;
            }
            $this->exec("DELETE FROM rentals WHERE asset = 'vehicle' AND asset_id = ?", $id);
            foreach (['vehicle_listings', 'vehicle_transfers', 'vehicle_installed_parts'] as $table) {
                $this->exec("DELETE FROM {$table} WHERE vehicle_id = ?", $id);
            }
            $this->exec('DELETE FROM vehicles WHERE id = ?', $id);
        }
    }

    /** Deja a cero todas las cuentas del dueño (también las deudas) contra la cuenta del sistema. */
    private function closeAccounts(string $ownerType, int $ownerId): void
    {
        $postings = [];
        foreach ($this->column('SELECT id FROM ledger_accounts WHERE owner_type = ? AND owner_id = ? FOR UPDATE', $ownerType, $ownerId) as $id) {
            if ($balance = $this->ledger->balance((int) $id)) {
                $postings[(int) $id] = -$balance;
            }
        }
        if ($postings) {
            $postings[$this->ledger->account('system', null, 'restarts')] = -array_sum($postings);
            $this->ledger->post('Reinicio de la cuenta', $postings, 'restart', $ownerId);
        }
    }

    private function exec(string $sql, int|string ...$args): void
    {
        $this->db->prepare($sql)->execute($args);
    }

    private function column(string $sql, int|string ...$args): array
    {
        $q = $this->db->prepare($sql);
        $q->execute($args);
        return $q->fetchAll(\PDO::FETCH_COLUMN);
    }
}
