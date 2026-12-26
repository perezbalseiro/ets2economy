<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

use Ets2Economy\Game\TrailerParts;

/**
 * Compatibilidad entre las piezas de un modelo. El juego dice con qué unidades encaja cada pieza (suitable_for: basta con tener una),
 * pero el catálogo guarda solo su nombre corto, y nombres como «stock» o «paint» se repiten en muchos huecos. Aquí se deduce a qué
 * hueco se refiere cada lista: el que tiene más de sus unidades. Comprobado con las configuraciones de concesionario del juego.
 */
final class PartFit
{
    /** Si varios huecos empatan, en qué hueco se suele apoyar una pieza. */
    private const PREFER = ['chassis', 'cabin', 'body', 'accessory/f_bumper', 'accessory/sideskirt', 'interior', 'accessory/f_grill', 'accessory/mirror'];
    private const PREFER_LOW = ['accessory/sideskirt', 'chassis', 'cabin', 'body', 'accessory/f_bumper'];

    /** @var array<string, array<string, true>> unidades que existen en cada hueco */
    private array $units = [];
    /** @var array<string, list<string>> hueco|suitable_for => huecos en los que se apoya */
    private array $cache = [];

    /**
     * @param array<string, list<array>> $partsBySlot todas las piezas del modelo
     * @param array<string, list<string>> $extra unidades de serie que no están en el catálogo, por hueco
     * @param ?TrailerParts $trailer combinaciones de chasis y caja del juego; null en los camiones
     */
    public function __construct(array $partsBySlot, array $extra = [], private readonly ?TrailerParts $trailer = null)
    {
        foreach ($partsBySlot as $slot => $parts) {
            foreach ($parts as $p) {
                $this->units[$slot][$p['unit']] = true;
            }
        }
        foreach ($extra as $slot => $names) {
            foreach ($names as $u) {
                $this->units[$slot][$u] = true;
            }
        }
    }

    /**
     * Huecos y unidades de una lista de códigos del juego («accessory/badge_c/v8» → accessory/badge_c: v8).
     * @param list<string> $codes
     * @return array<string, list<string>>
     */
    public static function unitsOf(array $codes): array
    {
        $out = [];
        foreach ($codes as $c) {
            $out[preg_replace('#^wheel/#', '', dirname($c))][] = basename($c);
        }
        return $out;
    }

    /** @return list<string> unidades que admite la pieza; vacía si encaja con todo */
    public static function wanted(array $part): array
    {
        $w = $part['suitable_for'] ? explode(',', $part['suitable_for']) : [];
        return in_array('*', $w, true) ? [] : $w;
    }

    /**
     * @param array<string, array> $installed pieza montada por hueco
     * @param array<string, list<string>> $fixed unidades de serie fuera del catálogo, por hueco
     */
    public function fits(array $part, array $installed, array $fixed = []): bool
    {
        $wanted = self::wanted($part);
        if (!$wanted) {
            return true;
        }
        foreach ($this->supports($part) as $slot) {
            $here = isset($installed[$slot]) ? [$installed[$slot]['unit']] : ($fixed[$slot] ?? []);
            if (array_intersect($here, $wanted)) {
                return true;
            }
        }
        return false;
    }

    /** ¿Admite ETS2 el chasis de este remolque con su caja? @param array<string, array> $installed pieza montada por hueco */
    public function pairs(array $installed): bool
    {
        return $this->trailer === null || $this->trailer->admits(array_column($installed, 'code'));
    }

    /** @return list<string> huecos cuya pieza decide si esta encaja */
    public function supports(array $part): array
    {
        $own = $part['slot'];
        return $this->cache[$own . '|' . $part['suitable_for']] ??= $this->find(self::wanted($part), $own);
    }

    /** @return list<string> */
    private function find(array $left, string $own): array
    {
        $out = [];
        while ($left) {
            $best = 0;
            $slots = [];
            foreach ($this->units as $slot => $units) {
                $n = $slot === $own ? 0 : count(array_filter($left, static fn (string $u): bool => isset($units[$u])));
                if ($n > $best) {
                    [$best, $slots] = [$n, [$slot]];
                } elseif ($n > 0 && $n === $best) {
                    $slots[] = $slot;
                }
            }
            if ($best === 0) {
                break;
            }
            $slots = self::prefer($slots, $own);
            $out = array_merge($out, $slots);
            $left = array_values(array_filter($left, function (string $u) use ($slots): bool {
                foreach ($slots as $s) {
                    if (isset($this->units[$s][$u])) {
                        return false;
                    }
                }
                return true;
            }));
        }
        return $out;
    }

    private static function prefer(array $slots, string $own): array
    {
        $order = match (true) {
            $own === 'accessory/r_fendr_top' => ['accessory/r_fender', ...self::PREFER],
            preg_match('#exhaust|sideskrt|b_detector#', $own) === 1 => self::PREFER_LOW,
            default => self::PREFER,
        };
        foreach (count($slots) > 1 ? $order : [] as $s) {
            if (in_array($s, $slots, true)) {
                return [$s];
            }
        }
        return $slots;
    }
}
