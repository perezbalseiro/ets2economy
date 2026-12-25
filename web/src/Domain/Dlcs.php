<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/** DLC de cada jugador, leídos por el cliente de los ficheros dlc_*.scs de su instalación (Steam solo baja los que tiene). */
final class Dlcs
{
    /** Fichero del juego => código de su manifiesto, cuando no es "eut2_" + el nombre del fichero. */
    private const FILES = [
        'balkan_e' => 'eut2_balkane', 'balkan_w' => 'eut2_balkanw', 'polar' => 'eut2_nordic',
        'daf_2021' => 'eut2_daf_21', 'daf_tuning_pack' => 'eut2_dafpack', 'daf_xf_electric' => 'eut2_daf_xfe',
        'dutch_style' => 'eut2_dtchstl', 'farm_machinery' => 'eut2_farm', 'feldbinder' => 'eut2_ffb',
        'forest_harvesting' => 'eut2_forest', 'hs_schoch' => 'eut2_schoch', 'iveco_sway' => 'eut2_ivc_sway',
        'kassbohrer' => 'eut2_kassboh', 'krone_agriculture' => 'eut2_kronea', 'man_tgx_2020' => 'eut2_man_tgx',
        'renault_etech_t' => 'eut2_retecht', 'renault_t_tuning' => 'eut2_renttun', 'scania_s_2024e' => 'eut2_scans24e',
        'tirsan' => 'eut2_tirs', 'volvo_fh_2021' => 'eut2_vlvfh5', 'volvo_fh_2024' => 'eut2_vlvfh6',
        'volvo_tuning_pack' => 'eut2_fhpack', 'wielton' => 'eut2_wiel',
    ];

    public function __construct(private readonly \PDO $db)
    {
    }

    /** "dlc_iberia.scs" → "eut2_iberia"; null si no es un fichero de DLC. */
    public static function codeOf(string $file): ?string
    {
        if (!preg_match('/^dlc_([a-z0-9_]{1,34})\.scs$/', strtolower($file), $m)) {
            return null;
        }
        return self::FILES[$m[1]] ?? 'eut2_' . $m[1];
    }

    /**
     * Sustituye los DLC del jugador por los instalados. Solo se guardan los que la web usa (mapas, vehículos y piezas).
     *
     * @param list<string> $files
     * @return array{maps:int, other:int}
     */
    public function sync(int $playerId, array $files): array
    {
        $codes = array_unique(array_filter(array_map(static fn ($f) => is_string($f) ? self::codeOf($f) : null, $files)));
        $maps = array_intersect($this->mapCodes(), $codes);
        $all = array_unique(array_merge($maps, array_intersect($this->vehicleCodes(), $codes)));
        $this->db->beginTransaction();
        try {
            $this->db->prepare('DELETE FROM player_dlcs WHERE player_id = ?')->execute([$playerId]);
            $ins = $this->db->prepare('INSERT INTO player_dlcs (player_id, dlc) VALUES (?, ?)');
            foreach ($all as $c) {
                $ins->execute([$playerId, $c]);
            }
            $this->db->prepare('UPDATE players SET dlcs_synced_at = NOW() WHERE id = ?')->execute([$playerId]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['maps' => count($maps), 'other' => count($all) - count($maps)];
    }

    public function syncedAt(int $playerId): ?string
    {
        $q = $this->db->prepare('SELECT dlcs_synced_at FROM players WHERE id = ?');
        $q->execute([$playerId]);
        return $q->fetchColumn() ?: null;
    }

    /** DLC que añaden zonas del mapa. @return list<string> */
    public function mapCodes(): array
    {
        return array_values(array_diff($this->db->query('SELECT code FROM dlcs')->fetchAll(\PDO::FETCH_COLUMN), $this->vehicleCodes()));
    }

    /** @return list<string> */
    private function vehicleCodes(): array
    {
        return $this->db->query('SELECT code FROM vehicle_dlcs')->fetchAll(\PDO::FETCH_COLUMN);
    }
}
