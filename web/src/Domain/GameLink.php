<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/** Lo último que el cliente de escritorio ha enviado desde la partida del jugador. */
final class GameLink
{
    /** El cliente envía una muestra cada 5 s con el juego abierto. */
    private const ONLINE_SECONDS = 60;

    public function __construct(private readonly \PDO $db)
    {
    }

    /** @return array{online:bool, live:?array, sync:?array, events:list<array>} */
    public function status(int $playerId): array
    {
        $q = $this->db->prepare('SELECT *, TIMESTAMPDIFF(SECOND, updated_at, NOW()) AS age FROM player_live WHERE player_id = ?');
        $q->execute([$playerId]);
        $row = $q->fetch() ?: null;
        $live = null;
        if ($row) {
            $d = (array) json_decode($row['payload'], true);
            $live = ['game_time' => (int) $row['game_time_min']];
            foreach (['speed_kmh', 'odometer_km', 'fuel_l'] as $k) {
                $live[$k] = is_numeric($d[$k] ?? null) ? (float) $d[$k] : 0.0;
            }
            foreach (['truck', 'from', 'to'] as $k) {
                $live[$k] = self::text($d[$k] ?? '');
            }
        }

        $q = $this->db->prepare("SELECT payload, received_at FROM telemetry_events WHERE player_id = ? AND event_type = 'save_sync' ORDER BY id DESC LIMIT 1");
        $q->execute([$playerId]);
        $sync = null;
        if ($r = $q->fetch()) {
            $d = (array) json_decode($r['payload'], true);
            $sync = ['when' => $r['received_at'], 'money' => (int) ($d['money'] ?? 0), 'experience' => (int) ($d['experience'] ?? 0)];
        }

        // Con el índice a la fuerza: por la clave primaria, MySQL recorre los eventos de todos los que han jugado después
        $q = $this->db->prepare(
            "SELECT e.event_type, e.game_time_min, e.payload FROM telemetry_events e JOIN (
                 SELECT id FROM telemetry_events FORCE INDEX (ix_player_type) WHERE player_id = ? AND event_type NOT IN ('save_sync', 'cargo_damage',
                     'truck_damage', 'trailer_damage', 'rest', 'tacho_infringement', 'tacho_summary') ORDER BY id DESC LIMIT 10
             ) l ON l.id = e.id ORDER BY e.id DESC"
        );
        $q->execute([$playerId]);
        $events = [];
        foreach ($q->fetchAll() as $r) {
            $events[] = ['type' => $r['event_type'], 'game_time' => (int) $r['game_time_min'],
                'detail' => self::detail((array) json_decode($r['payload'], true))];
        }
        return ['online' => $row !== null && (int) $row['age'] < self::ONLINE_SECONDS, 'live' => $live, 'sync' => $sync, 'events' => $events];
    }

    /** Resumen de un evento con los atributos del SDK que trae: "valencia → madrid · 357 km · 1150 €". */
    private static function detail(array $d): string
    {
        $parts = [];
        $from = self::text($d['source.city.id'] ?? $d['source.name'] ?? '');
        $to = self::text($d['destination.city.id'] ?? $d['target.name'] ?? '');
        if ($from !== '' || $to !== '') {
            $parts[] = $from . ' → ' . $to;
        }
        if (is_string($d['cargo'] ?? $d['cargo.id'] ?? null)) {
            $parts[] = self::text($d['cargo'] ?? $d['cargo.id']);
        }
        if (is_numeric($d['distance.km'] ?? null)) {
            $parts[] = round((float) $d['distance.km']) . ' km';
        }
        foreach (['revenue', 'income', 'pay.amount', 'fine.amount', 'cancel.penalty'] as $k) {
            if (is_numeric($d[$k] ?? null)) {
                $parts[] = round((float) $d[$k]) . ' €';
                break;
            }
        }
        return implode(' · ', $parts);
    }

    private static function text(mixed $v): string
    {
        return is_string($v) ? mb_substr($v, 0, 80) : '';
    }
}
