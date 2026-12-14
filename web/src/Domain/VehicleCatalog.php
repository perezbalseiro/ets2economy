<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Catálogo de vehículos sacado de los ficheros del juego (migración 0009, tools/vehicles):
 * modelos, configuraciones del concesionario y todas las piezas y mejoras de cada modelo.
 */
final class VehicleCatalog
{
    /** Huecos principales, en el orden en que se muestran. El resto son accesorios, ruedas o pinturas. */
    public const MAIN_SLOTS = ['chassis', 'cabin', 'engine', 'transmission', 'interior', 'head_light', 'body', 'paint_job'];

    public function __construct(private readonly \PDO $db)
    {
    }

    /** @return list<array> modelos con su precio "desde" (la configuración más barata) y el número de mejoras. */
    public function models(?string $kind = null): array
    {
        $sql = 'SELECT m.*, d.name AS dlc_name, c.from_cents, c.configs, COALESCE(p.parts, 0) AS parts
                FROM vehicle_models m LEFT JOIN vehicle_dlcs d ON d.code = m.dlc
                LEFT JOIN (SELECT model_code, MIN(price_cents) AS from_cents, COUNT(*) AS configs FROM vehicle_configs GROUP BY model_code) c
                       ON c.model_code = m.code
                LEFT JOIN (SELECT model_code, COUNT(*) AS parts FROM vehicle_parts GROUP BY model_code) p ON p.model_code = m.code'
            . ($kind ? ' WHERE m.kind = ?' : '') . ' ORDER BY m.kind = \'bus\', m.kind, m.brand, m.sort';
        $q = $this->db->prepare($sql);
        $q->execute($kind ? [$kind] : []);
        return $q->fetchAll();
    }

    public function model(string $slugOrCode): ?array
    {
        $q = $this->db->prepare('SELECT m.*, d.name AS dlc_name FROM vehicle_models m LEFT JOIN vehicle_dlcs d ON d.code = m.dlc
                                 WHERE m.slug = ? OR m.code = ?');
        $q->execute([$slugOrCode, $slugOrCode]);
        return $q->fetch() ?: null;
    }

    /** @return list<array> configuraciones de concesionario del modelo, con sus piezas resueltas. */
    public function configs(string $modelCode): array
    {
        $q = $this->db->prepare('SELECT * FROM vehicle_configs WHERE model_code = ? ORDER BY price_cents');
        $q->execute([$modelCode]);
        $rows = $q->fetchAll();
        foreach ($rows as &$r) {
            $r['part_rows'] = $this->resolve($modelCode, json_decode((string) $r['parts'], true) ?: []);
        }
        return $rows;
    }

    public function config(int $id): ?array
    {
        $q = $this->db->prepare('SELECT * FROM vehicle_configs WHERE id = ?');
        $q->execute([$id]);
        $r = $q->fetch();
        if (!$r) {
            return null;
        }
        $r['part_rows'] = $this->resolve($r['model_code'], json_decode((string) $r['parts'], true) ?: []);
        return $r;
    }

    /**
     * Piezas por código (las del modelo y, para ruedas, las comunes). Las que no tienen precio en el juego
     * (insignias, piezas fijas) no están en el catálogo y se ignoran.
     * @param list<string> $codes
     * @return list<array>
     */
    public function resolve(string $modelCode, array $codes): array
    {
        if (!$codes) {
            return [];
        }
        $generic = $this->genericFor($modelCode);
        $in = implode(',', array_fill(0, count($codes), '?'));
        $q = $this->db->prepare("SELECT * FROM vehicle_parts WHERE model_code IN (?, ?) AND code IN ({$in})");
        $q->execute([$modelCode, $generic, ...$codes]);
        $bySlot = [];
        foreach ($q->fetchAll() as $p) {
            $bySlot[$p['slot']] = $p;   // un hueco, una pieza
        }
        return array_values($bySlot);
    }

    /** '_truck' o '_trailer': conjunto de ruedas y neumáticos comunes del tipo del modelo. */
    public function genericFor(string $modelCode): string
    {
        $q = $this->db->prepare('SELECT kind FROM vehicle_models WHERE code = ?');
        $q->execute([$modelCode]);
        return '_' . ($q->fetchColumn() ?: 'truck');
    }

    /**
     * Todas las piezas y mejoras disponibles para un modelo, agrupadas por hueco.
     * @return array<string, list<array>>
     */
    public function partsBySlot(string $modelCode, bool $withGeneric = true): array
    {
        $codes = [$modelCode];
        if ($withGeneric) {
            $codes[] = $this->genericFor($modelCode);
        }
        $in = implode(',', array_fill(0, count($codes), '?'));
        $q = $this->db->prepare("SELECT * FROM vehicle_parts WHERE model_code IN ({$in}) ORDER BY slot, price_cents, name");
        $q->execute($codes);
        $out = [];
        foreach ($q->fetchAll() as $p) {
            $out[$p['slot']][] = $p;
        }
        uksort($out, [self::class, 'compareSlots']);
        return $out;
    }

    public function part(int $id): ?array
    {
        $q = $this->db->prepare('SELECT * FROM vehicle_parts WHERE id = ?');
        $q->execute([$id]);
        return $q->fetch() ?: null;
    }

    /** Piezas principales primero, luego accesorios y ruedas por nombre. */
    public static function compareSlots(string $a, string $b): int
    {
        $ia = array_search($a, self::MAIN_SLOTS, true);
        $ib = array_search($b, self::MAIN_SLOTS, true);
        $ia = $ia === false ? 100 + (str_starts_with($a, 'wheel/') ? 50 : 0) : $ia;
        $ib = $ib === false ? 100 + (str_starts_with($b, 'wheel/') ? 50 : 0) : $ib;
        return $ia <=> $ib ?: strcmp($a, $b);
    }

    /** Grupo de un hueco para la interfaz: main, accessory, paint o wheel. */
    public static function slotGroup(string $slot): string
    {
        return match (true) {
            $slot === 'paint_job' || str_starts_with($slot, 'paint_job/') => 'paint',
            str_starts_with($slot, 'accessory/') => 'accessory',
            str_starts_with($slot, 'wheel/') || in_array($slot, ['f_tire', 'r_tire', 'f_rim', 'r_rim', 'f_hub', 'r_hub', 'f_nuts',
                'r_nuts', 'f_disc', 'r_disc', 'f_cover', 'r_cover', 'f_wheel', 'r_wheel', 't_wheel'], true)
                || str_starts_with($slot, 'trailer_wheel/') => 'wheel',
            default => 'main',
        };
    }

    /** Totales públicos del catálogo (portada del catálogo y guía). */
    public function totals(): array
    {
        return $this->db->query(
            "SELECT (SELECT COUNT(*) FROM vehicle_models WHERE kind = 'truck') AS trucks,
                    (SELECT COUNT(*) FROM vehicle_models WHERE kind = 'trailer') AS trailers,
                    (SELECT COUNT(*) FROM vehicle_models WHERE kind = 'bus') AS buses,
                    (SELECT COUNT(*) FROM vehicle_parts) AS parts,
                    (SELECT COUNT(*) FROM vehicle_configs) AS configs"
        )->fetch();
    }
}
