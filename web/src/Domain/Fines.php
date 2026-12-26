<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Cobro de las multas de ETS2, con los importes de Economy. Se cobran juntas al acabar el viaje y no al ponerlas: cambiar el
 * saldo hace que el programa vuelva a cargar la partida, y eso no puede pasar en marcha.
 */
final class Fines
{
    /** La misma infracción repetida en menos minutos de juego es una sola multa. */
    private const SAME_MIN = 10;

    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger)
    {
    }

    /** Cobra las multas pendientes del jugador, también las puestas sin trabajo. Devuelve el total en céntimos. */
    public function settle(int $playerId, ?int $tripId, int $gameTime): int
    {
        $q = $this->db->prepare(
            "SELECT id, trip_id, game_time_min, payload FROM telemetry_events
             WHERE player_id = ? AND event_type = 'fine' AND charged_cents IS NULL ORDER BY game_time_min, id FOR UPDATE"
        );
        $q->execute([$playerId]);
        $mark = $this->db->prepare('UPDATE telemetry_events SET charged_cents = ? WHERE id = ?');
        $last = [];
        $total = 0;
        foreach ($q->fetchAll() as $r) {
            $offence = self::offence((array) json_decode($r['payload'], true));
            $time = (int) $r['game_time_min'];
            $repeated = isset($last[$offence]) && $time - $last[$offence] < self::SAME_MIN;
            $cents = $repeated ? 0 : Economy::fine($offence);
            if (!$repeated) {
                $last[$offence] = $time;
                (new VehicleState($this->db))->fine($playerId, $r['trip_id'] === null ? null : (int) $r['trip_id'], $time, $offence, $cents);
            }
            $mark->execute([$cents, $r['id']]);
            $total += $cents;
        }
        if ($total > 0) {
            $this->ledger->post('Multas', [(new Banking($this->db, $this->ledger))->payer('player', $playerId, $total) => -$total,
                $this->ledger->account('system', null, 'fines') => $total], 'fine', $tripId, $gameTime);
        }
        return $total;
    }

    public static function offence(array $event): string
    {
        return is_string($event['fine.offence'] ?? null) ? $event['fine.offence'] : '';
    }
}
