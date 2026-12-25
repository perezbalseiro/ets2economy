<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/** Lo que pasa en el servidor: entregas recientes y portes en curso (mapa, portada, panel). */
final class Activity
{
    public function __construct(private readonly \PDO $db)
    {
    }

    private const JOB_SELECT = "SELECT j.id, j.status, j.cargo, j.mass_kg, j.required_license, j.reward_cents, j.paid_cents, j.deadline_game_time_min,
                c.name AS cargo_name, c.name_en AS cargo_name_en, l.distance_km, l.cargo_damage,
                l.started_game_time_min, l.delivered_game_time_min,
                f.code AS from_code, f.slug AS from_slug, f.name AS from_name, f.name_en AS from_name_en, f.lat AS from_lat, f.lon AS from_lon,
                fc.iso2 AS from_country,
                t.code AS to_code, t.slug AS to_slug, t.name AS to_name, t.name_en AS to_name_en, t.lat AS to_lat, t.lon AS to_lon,
                tc.iso2 AS to_country,
                u.display_name AS driver, p.id AS player_id, p.game_time_min AS player_time,
                lt.name AS license_name, lt.name_en AS license_name_en
         FROM jobs j JOIN job_legs l ON l.job_id = j.id AND l.seq = 1
         JOIN cargo_types c ON c.code = j.cargo
         JOIN cities f ON f.code = l.from_city JOIN countries fc ON fc.code = f.country_code
         JOIN cities t ON t.code = l.to_city JOIN countries tc ON tc.code = t.country_code
         JOIN players p ON p.id = j.assigned_player_id JOIN users u ON u.id = p.user_id
         JOIN license_types lt ON lt.code = j.required_license";

    /** Portes aceptados que aún no se han entregado. */
    public function activeJobs(int $limit = 200): array
    {
        return $this->db->query(self::JOB_SELECT . " WHERE j.status IN ('assigned','in_progress') ORDER BY j.id DESC LIMIT " . max(1, $limit))
            ->fetchAll();
    }

    public function recentDeliveries(int $limit = 8, ?int $playerId = null): array
    {
        $sql = self::JOB_SELECT . " WHERE j.status = 'delivered'" . ($playerId ? ' AND p.id = ' . $playerId : '')
            . ' ORDER BY l.delivered_game_time_min IS NULL, j.id DESC LIMIT ' . max(1, $limit);
        return $this->db->query($sql)->fetchAll();
    }

    /** Conductores por ciudad (dónde está cada jugador ahora). @return array<string,int> */
    public function driversByCity(): array
    {
        return $this->db->query('SELECT current_city, COUNT(*) FROM players GROUP BY current_city')->fetchAll(\PDO::FETCH_KEY_PAIR);
    }
}
