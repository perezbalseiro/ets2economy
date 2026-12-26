<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Trabajo de introducción: la entrega con la que ETS2 obliga a empezar. No sale de la bolsa, pero se paga con la misma tarifa,
 * con los km que marca el juego al cogerlo.
 */
final class IntroJob
{
    /** Céntimos por km si la web no conoce la carga. */
    private const DEFAULT_RATE_CENTS_KM = 190;

    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger)
    {
    }

    /**
     * Paga la primera entrega de la carrera si no era de la bolsa y aún no se había pagado. Se puede llamar cuantas veces se quiera.
     * Si ya hay una transacción abierta, trabaja dentro de ella.
     *
     * @return int céntimos pagados ahora
     */
    public function settle(int $playerId): int
    {
        $own = !$this->db->inTransaction();
        if ($own) {
            $this->db->beginTransaction();
        }
        try {
            $q = $this->db->prepare(
                "SELECT t.id, t.job_id, t.paid_cents, t.from_city, t.to_city, t.planned_km, t.distance_km, t.cargo_damage, t.finished_game_min, c.rate_cents_km
                 FROM trips t LEFT JOIN cargo_types c ON c.code = t.cargo_id
                 WHERE t.player_id = ? AND t.status = 'delivered' ORDER BY t.id LIMIT 1 FOR UPDATE"
            );
            $q->execute([$playerId]);
            $t = $q->fetch();
            $pay = 0;
            if ($t && $t['job_id'] === null && $t['paid_cents'] === null) {
                $pay = self::pay((float) ($t['planned_km'] ?: $t['distance_km']), $t['rate_cents_km'] === null ? null : (int) $t['rate_cents_km'], (float) $t['cargo_damage']);
                $this->db->prepare('UPDATE trips SET paid_cents = ? WHERE id = ?')->execute([$pay, $t['id']]);
                if ($pay > 0) {
                    $this->ledger->post("Trabajo de introducción {$t['from_city']} → {$t['to_city']}", [$this->ledger->account('player', $playerId, 'cash') => $pay,
                        $this->ledger->account('system', null, 'jobs') => -$pay], 'intro_job', (int) $t['id'], (int) $t['finished_game_min']);
                }
            }
            if ($own) {
                $this->db->commit();
            }
        } catch (\Throwable $e) {
            if ($own) {
                $this->db->rollBack();
            }
            throw $e;
        }
        return $pay;
    }

    /** El camión es siempre de la empresa: se cobra la parte del conductor, menos los daños de la carga. */
    public static function pay(float $km, ?int $rateCentsKm, float $damage): int
    {
        $freight = max(Economy::MIN_FREIGHT_CENTS, (int) round($km * ($rateCentsKm ?? self::DEFAULT_RATE_CENTS_KM) / 100) * 100);
        return (int) round(Economy::pay($freight, false) * (1 - min(1.0, max(0.0, $damage))));
    }
}
