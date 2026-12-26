<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

use Ets2Economy\Game\TrailerParts;

/**
 * Tienda: cambiar las piezas de un vehículo propio por otras del catálogo y añadir accesorios. Reparar o renovar la misma pieza
 * es cosa del Taller. Lo montado queda en vehicle_installed_parts (una pieza por hueco), de donde sale el camión de la partida.
 */
final class Store
{
    /** Secciones de la tienda, en orden. */
    public const CATEGORIES = ['mechanics', 'cabin', 'exterior', 'lights', 'wheels', 'paint', 'decor'];

    /** Ruedas completas de versiones antiguas del juego: chocarían con las actuales, que van por piezas (neumático, llanta, buje…). */
    private const LEGACY_SLOTS = ['f_rim', 'r_rim', 'f_wheel', 'r_wheel', 't_wheel'];

    /** Sin estos huecos ocupados el vehículo no sirve, tenga el modelo la configuración que tenga. */
    private const ESSENTIAL = [
        'chassis', 'cabin', 'engine', 'transmission', 'interior', 'head_light', 'body', 'paint_job',
        'f_tire', 'f_disc', 'f_hub', 'f_nuts', 'r_tire', 'r_disc', 'r_hub', 'r_nuts',
        'trailer_wheel/f_tire', 'trailer_wheel/f_disc', 'trailer_wheel/f_hub', 'trailer_wheel/f_nuts',
        'trailer_wheel/r_tire', 'trailer_wheel/r_disc', 'trailer_wheel/r_hub', 'trailer_wheel/r_nuts',
        'accessory/mirror', 'accessory/f_mirror', 'accessory/s_mirror', 'accessory/steering_w', 'accessory/doorhndl', 'accessory/doorstep',
    ];

    /** En un remolque, el juego solo admite ciertas parejas de estas dos piezas: cada una, con la otra. */
    private const TRAILER_PAIR = ['chassis' => 'body', 'body' => 'chassis'];

    /** Pinturas del juego con el color a elegir (name_en). */
    private const CUSTOM_COLOUR = ['Custom Colour', 'Custom Metallic Colour'];

    private VehicleCatalog $catalog;
    private VehicleMarket $market;
    private VehicleState $state;

    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger)
    {
        $this->catalog = new VehicleCatalog($db);
        $this->market = new VehicleMarket($db, $ledger);
        $this->state = new VehicleState($db);
    }

    // ------------------------------------------------------------------ reglas

    public static function price(array $part): int
    {
        return (int) $part['price_cents'];
    }

    public static function sells(string $slot): bool
    {
        return !in_array($slot, self::LEGACY_SLOTS, true);
    }

    public static function category(string $slot): string
    {
        $s = preg_replace('#^accessory/#', '', $slot);
        return match (true) {
            VehicleCatalog::slotGroup($slot) === 'paint' => 'paint',
            VehicleCatalog::slotGroup($slot) === 'wheel' => 'wheels',
            in_array($s, ['engine', 'transmission', 'chassis', 'body', 'tank', 'air_tank', 'filter'], true) || str_starts_with($s, 'exhaust_') => 'mechanics',
            in_array($s, ['cabin', 'interior', 'steering_w', 'codrv_seat', 'carpet', 'curtain_f', 'doortrim', 'cab_door', 'b_detector'], true) => 'cabin',
            in_array($s, ['head_light', 'beacon', 'markers', 'r_light'], true) || preg_match('/^(f_light|intlight|f_turn_light)/', $s) === 1 => 'lights',
            preg_match('/^(toy|set_)/', $s) === 1 || in_array($s, ['l_pillow', 'cup_holder', 'drv_plate', 'codrv_plate'], true) => 'decor',
            default => 'exterior',
        };
    }

    public static function customColour(array $part): bool
    {
        return $part['slot'] === 'paint_job' && in_array($part['name_en'], self::CUSTOM_COLOUR, true);
    }

    /** Componente de desgaste (columnas wear_* de vehicles) que queda a estrenar al montar una pieza en ese hueco. */
    public static function renews(string $slot): ?string
    {
        return match (true) {
            in_array($slot, ['engine', 'transmission', 'cabin', 'chassis', 'body'], true) => $slot,
            in_array($slot, ['r_tire', 'trailer_wheel/r_tire'], true) => 'wheels',
            default => null,
        };
    }

    /**
     * Qué pasa al montar $part (o al vaciar $slot si es null): las piezas que encajaban y dejan de hacerlo se cambian por la compatible
     * más parecida o, si no hay ninguna y no son imprescindibles, se quitan. Las que ya venían de fábrica sin encajar no se tocan.
     *
     * @param array<string, array> $installed pieza montada por hueco
     * @param array<string, list<array>> $options piezas que el jugador puede comprar, por hueco
     * @param array<string, list<string>> $fixed unidades de serie fuera del catálogo, por hueco
     * @return array{replaced:list<array{old:array, new:array}>, removed:list<array>}
     */
    public static function consequences(PartFit $fit, array $installed, string $slot, ?array $part, array $options, array $fixed): array
    {
        $parts = $installed;
        unset($parts[$slot]);
        if ($part !== null) {
            $parts[$slot] = $part;
        }
        $misfit = array_filter($installed, static fn (array $p): bool => !$fit->fits($p, $installed, $fixed));
        // La pareja que ya estaba mal solo se corrige al cambiar una de las dos
        $pairs = isset(self::TRAILER_PAIR[$slot]) || $fit->pairs($installed);
        // El chasis y la caja se necesitan el uno al otro: se cambia el que no se está comprando
        $paired = static fn (string $s, array $parts): bool => !$pairs || $s === $slot || !isset(self::TRAILER_PAIR[$s]) || $fit->pairs($parts);
        // Un cambio puede arrastrar otro (chasis → faldón → luces del faldón): se repite hasta que todo encaja
        for ($round = 0, $changed = true; $changed; $round++) {
            if ($round === 10) {
                throw new GameError('err.part_no_replacement');
            }
            $changed = false;
            foreach ($parts as $s => $p) {
                if (!isset($parts[$s]) || ((isset($misfit[$s]) || $fit->fits($p, $parts, $fixed)) && $paired($s, $parts))) {
                    continue;
                }
                if ($s === $slot) {
                    throw new GameError('err.part_unfit');
                }
                $new = null;
                $alike = 0;
                foreach ($options[$s] ?? [] as $o) {
                    if (!$fit->fits($o, $parts, $fixed) || !$paired($s, [$s => $o] + $parts)) {
                        continue;
                    }
                    $n = similar_text($o['code'], $p['code']);
                    if ($n > $alike || ($n === $alike && self::price($o) < self::price($new))) {
                        [$new, $alike] = [$o, $n];
                    }
                }
                if ($new === null && in_array($s, self::ESSENTIAL, true)) {
                    throw new GameError('err.part_no_replacement');
                }
                if ($new === null) {
                    unset($parts[$s]);
                } else {
                    $parts[$s] = $new;
                }
                $changed = true;
            }
        }
        if (isset(self::TRAILER_PAIR[$slot]) && !$fit->pairs($parts)) {
            throw new GameError('err.part_no_replacement');
        }
        $replaced = $removed = [];
        foreach (array_diff_key($installed, [$slot => true]) as $s => $old) {
            if (!isset($parts[$s])) {
                $removed[] = $old;
            } elseif ((int) $parts[$s]['id'] !== (int) $old['id']) {
                $replaced[] = ['old' => $old, 'new' => $parts[$s]];
            }
        }
        return ['replaced' => $replaced, 'removed' => $removed];
    }

    // ------------------------------------------------------------------ consultas

    /**
     * Todo lo que hace falta para la tienda de un vehículo.
     * @return array{installed:array<string, array>, options:array<string, list<array>>, fit:PartFit, fixed:array<string, list<string>>, essential:list<string>}
     */
    public function garage(int $playerId, array $vehicle): array
    {
        $model = (string) $vehicle['model_code'];
        $installed = $this->market->installed((int) $vehicle['id']);
        [$fixed, $all, $essential] = $this->factory($model, $installed);
        $catalog = $this->catalog->partsBySlot($model);
        $fit = new PartFit($catalog, $all, $vehicle['kind'] === 'trailer' && TrailerParts::known($model) ? new TrailerParts($model) : null);
        $players = new Players($this->db);
        $allowed = [];
        $options = [];
        foreach ($catalog as $slot => $parts) {
            foreach (self::sells($slot) ? $parts : [] as $p) {
                $p['dlc_ok'] = $allowed[(string) $p['dlc']] ??= $players->canUseDlc($playerId, $p['dlc']);
                $p['fits'] = $fit->fits($p, $installed, $fixed);
                $options[$slot][] = $p;
            }
        }
        // Un chasis o una caja sin pareja posible en este remolque (los de conjuntos dobles, por ejemplo) no se ofrece
        foreach (array_intersect_key(self::TRAILER_PAIR, $options) as $slot => $other) {
            $partners = array_filter($options[$other] ?? [], static fn (array $o): bool => $o['dlc_ok']);
            foreach ($options[$slot] as &$p) {
                $with = [$slot => $p] + $installed;
                $possible = $fit->pairs($with);
                foreach ($possible ? [] : $partners as $o) {
                    if ($possible = $fit->pairs([$other => $o] + $with)) {
                        break;
                    }
                }
                $p['fits'] = $p['fits'] && $possible;
            }
            unset($p);
        }
        return ['installed' => $installed, 'options' => $options, 'fit' => $fit, 'fixed' => $fixed, 'essential' => $essential];
    }

    /**
     * Piezas que hacen falta para poder montar otra.
     * @return array<string, list<array>> por hueco
     */
    public static function needs(array $garage, array $part): array
    {
        $out = [];
        foreach ($garage['fit']->supports($part) as $slot) {
            $ok = array_filter($garage['options'][$slot] ?? [], static fn (array $p): bool => in_array($p['unit'], PartFit::wanted($part), true));
            if ($ok) {
                $out[$slot] = array_values($ok);
            }
        }
        return $out;
    }

    /**
     * Presupuesto de montar una pieza, con los cambios que arrastra.
     * @return array{part:array, total:int, replaced:list<array{old:array, new:array}>, removed:list<array>}
     */
    public function quote(int $playerId, array $vehicle, int $partId, ?array $garage = null): array
    {
        $g = $garage ?? $this->garage($playerId, $vehicle);
        $part = $this->catalog->part($partId) ?? throw new GameError('err.part_unknown');
        $known = array_filter($g['options'][$part['slot']] ?? [], static fn (array $p): bool => (int) $p['id'] === $partId);
        $part = reset($known) ?: throw new GameError('err.part_unfit');
        if (!$part['dlc_ok']) {
            throw new GameError('err.vehicle_dlc');
        }
        if ((int) ($g['installed'][$part['slot']]['id'] ?? 0) === $partId && !self::customColour($part)) {
            throw new GameError('err.part_same');
        }
        if (!$part['fits']) {
            throw new GameError('err.part_unfit');
        }
        $buyable = array_map(static fn (array $l): array => array_filter($l, static fn (array $p): bool => $p['dlc_ok']), $g['options']);
        $c = self::consequences($g['fit'], $g['installed'], $part['slot'], $part, $buyable, $g['fixed']);
        return ['part' => $part, 'total' => self::price($part) + array_sum(array_map(static fn (array $r): int => self::price($r['new']), $c['replaced'])),
            'replaced' => $c['replaced'], 'removed' => $c['removed']];
    }

    // ------------------------------------------------------------------ acciones

    /**
     * Compra y monta una pieza. Las piezas que se quitan se desechan.
     * @param ?int $expected total que vio el jugador; si ya no es ese, no se cobra
     * @return array presupuesto cobrado
     */
    public function buy(array $player, int $vehicleId, int $partId, ?string $colour = null, ?int $expected = null): array
    {
        return $this->tx(function () use ($player, $vehicleId, $partId, $colour, $expected): array {
            $v = $this->market->own($player, $vehicleId, true);
            $q = $this->quote((int) $player['id'], $v, $partId);
            $paint = null;
            if (self::customColour($q['part'])) {
                $paint = preg_match('/^#?([0-9a-f]{6})$/i', (string) $colour, $m) ? strtoupper($m[1]) : throw new GameError('err.part_colour');
                if ((int) ($this->market->installed($vehicleId)['paint_job']['id'] ?? 0) === $partId && $v['paint_color'] === $paint) {
                    throw new GameError('err.part_same');
                }
            }
            if ($expected !== null && $expected !== $q['total']) {
                throw new GameError('err.part_price_changed');
            }
            $cash = $this->ledger->account('player', (int) $player['id'], 'cash');
            if ($this->ledger->balanceForUpdate($cash) < $q['total']) {
                throw new GameError('err.no_money');
            }
            $extra = count($q['replaced']);
            $name = $q['part']['name'] . ($extra ? " (+{$extra})" : '');
            if ($q['total'] > 0) {
                $this->ledger->post($this->market->label($vehicleId) . ' · ' . $name,
                    [$cash => -$q['total'], $this->ledger->account('system', null, 'store') => $q['total']], 'vehicle_part', $vehicleId,
                    (int) $player['game_time_min']);
            }
            foreach ([$q['part'], ...array_column($q['replaced'], 'new')] as $p) {
                $this->mount($vehicleId, $p);
            }
            foreach ($q['removed'] as $p) {
                $this->unmount($vehicleId, $p['slot']);
            }
            if ($q['part']['slot'] === 'paint_job') {
                $this->db->prepare('UPDATE vehicles SET paint_color = ? WHERE id = ?')->execute([$paint, $vehicleId]);
            }
            $this->market->refreshValue($vehicleId);
            $this->state->log($vehicleId, 'upgrade', ['slot' => $q['part']['slot'], 'name' => $name], $q['total'], (int) $player['id'], null, (int) $player['game_time_min']);
            return $q;
        });
    }

    /** Quita un accesorio que no es imprescindible. No devuelve dinero. */
    public function remove(array $player, int $vehicleId, string $slot): void
    {
        $this->tx(function () use ($player, $vehicleId, $slot): void {
            $v = $this->market->own($player, $vehicleId, true);
            $g = $this->garage((int) $player['id'], $v);
            if (!isset($g['installed'][$slot])) {
                throw new GameError('err.part_unknown');
            }
            if (in_array($slot, $g['essential'], true)) {
                throw new GameError('err.part_essential');
            }
            // Quitar es gratis, así que no puede arrastrar cambios de otras piezas
            $c = self::consequences($g['fit'], $g['installed'], $slot, null, [], $g['fixed']);
            if ($c['removed']) {
                throw new GameError('err.part_needed');
            }
            $this->unmount($vehicleId, $slot);
            $this->market->refreshValue($vehicleId);
        });
    }

    // ------------------------------------------------------------------ internos

    /**
     * Lo que el modelo trae de serie y no se vende (insignias, cables…), que el catálogo no tiene, y los huecos que el jugador
     * no puede vaciar: los básicos y los que llevan todas las configuraciones del modelo.
     * @return array{0:array<string, list<string>>, 1:array<string, list<string>>, 2:list<string>} de la configuración más parecida, de todas, huecos
     */
    private function factory(string $model, array $installed): array
    {
        $codes = array_column($installed, 'code');
        $best = $all = [];
        $score = -1;
        $common = null;
        foreach ($this->catalog->configs($model) as $c) {
            $list = json_decode((string) $c['parts'], true) ?: [];
            $slots = array_column($c['part_rows'], 'slot');
            $common = $common === null ? $slots : array_intersect($common, $slots);
            $unsold = array_diff($list, array_column($c['part_rows'], 'code'));
            $all = array_merge($all, $unsold);
            $n = count(array_intersect($codes, $list));
            if ($n > $score) {
                [$score, $best] = [$n, $unsold];
            }
        }
        return [PartFit::unitsOf($best), PartFit::unitsOf(array_unique($all)), array_values(array_unique([...self::ESSENTIAL, ...($common ?? [])]))];
    }

    private function mount(int $vehicleId, array $part): void
    {
        $this->db->prepare('REPLACE INTO vehicle_installed_parts (vehicle_id, slot, part_id) VALUES (?, ?, ?)')
            ->execute([$vehicleId, $part['slot'], $part['id']]);
        if ($component = self::renews($part['slot'])) {
            $this->state->renew($vehicleId, $component);
        }
    }

    private function unmount(int $vehicleId, string $slot): void
    {
        $this->db->prepare('DELETE FROM vehicle_installed_parts WHERE vehicle_id = ? AND slot = ?')->execute([$vehicleId, $slot]);
    }

    private function tx(callable $fn): mixed
    {
        $this->db->beginTransaction();
        try {
            $r = $fn();
            $this->db->commit();
            return $r;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
