<?php
declare(strict_types=1);

namespace Ets2Economy\Game;

use Ets2Economy\Sii\SiiDocument;

/**
 * Pone en la partida el camión y el remolque que el jugador conduce en la web, con sus piezas y su desgaste, y quita los que haya
 * comprado dentro del juego.
 *
 * El camión está en varios sitios del guardado: la lista del jugador (con su registro de beneficios en la misma posición), una
 * plaza del garaje de la sede y dos player_vehicles, el asignado y el primero de los propios. El remolque, en la lista del jugador
 * (con su registro de uso y su definición en la misma posición) y en la del garaje; un tren de carretera es una cadena de remolques.
 * Se les reconoce por la matrícula, porque el juego cambia los ids cada vez que guarda.
 */
final class OwnedVehicles
{
    /** Atributos de un camión nuevo, los de ETS2 1.62. Los que no conozca la versión del guardado se omiten. */
    private const TRUCK = [
        'engine_wear' => '0', 'transmission_wear' => '0', 'cabin_wear' => '0', 'engine_wear_unfixable' => '0', 'transmission_wear_unfixable' => '0',
        'cabin_wear_unfixable' => '0', 'fuel_relative' => '1', 'rheostat_factor' => '0.75',
        'user_mirror_rot' => ['(1; 0, 0, 0)', '(1; 0, 0, 0)', '(1; 0, 0, 0)', '(1; 0, 0, 0)', '(1; 0, 0, 0)', '(1; 0, 0, 0)', '(1; 0, 0, 0)', '(1; 0, 0, 0)', '(1; 0, 0, 0)'],
        'user_head_offset' => '(0, 0, 0)', 'user_fov' => '0', 'user_wheel_up_down' => '0', 'user_wheel_front_back' => '0',
        'user_mouse_left_right_default' => '0', 'user_mouse_up_down_default' => '0', 'purchase_time' => '0', 'passenger_mass' => '0',
        'requested_passenger_mass' => '0', 'accessories' => '0', 'odometer' => '0', 'odometer_float_part' => '0', 'integrity_odometer' => '0',
        'integrity_odometer_float_part' => '0', 'trip_fuel_l' => '0', 'trip_fuel' => '0', 'trip_recuperation_kwh' => '0', 'trip_recuperation' => '0',
        'trip_distance_km' => '0', 'trip_distance' => '0', 'trip_time_min' => '0', 'trip_time' => '0', 'license_plate' => '""',
        'license_plate_type' => '""', 'chassis_wear' => '0', 'chassis_wear_unfixable' => '0', 'wheels_wear' => '0', 'wheels_wear_unfixable' => '0',
        'sliding_axle_offset' => '0',
    ];
    /** Atributos de un remolque nuevo, con el mismo criterio. */
    private const TRAILER = [
        'trailer_definition' => 'null', 'oversize' => 'false', 'cargo_mass' => '0', 'cargo_damage' => '0', 'virtual_rear_wheels_offset' => '0',
        'slave_trailer' => 'null', 'is_private' => 'true', 'trailer_body_wear' => '0', 'trailer_body_wear_unfixable' => '0', 'accessories' => '0',
        'odometer' => '0', 'odometer_float_part' => '0', 'integrity_odometer' => '0', 'integrity_odometer_float_part' => '0', 'trip_fuel_l' => '0',
        'trip_fuel' => '0', 'trip_recuperation_kwh' => '0', 'trip_recuperation' => '0', 'trip_distance_km' => '0', 'trip_distance' => '0',
        'trip_time_min' => '0', 'trip_time' => '0', 'license_plate' => '""', 'license_plate_type' => '""', 'chassis_wear' => '0',
        'chassis_wear_unfixable' => '0', 'wheels_wear' => '0', 'wheels_wear_unfixable' => '0', 'sliding_axle_offset' => '0',
    ];
    /** Solo se escriben las que haya que cambiar de una pieza del camión. */
    private const PARTS = ['engine', 'transmission', 'cabin', 'chassis'];

    private int $next = 1;

    public function __construct(private readonly SiiDocument $doc)
    {
    }

    /**
     * @param ?array{model:string, plate:string, odometer_km:int, wear:array<string, array{wear:float, unfixable:float}>,
     *               parts:array<string, array{unit:string, suitable:list<string>, usable:bool}>, paint_color:?string} $truck null si conduce
     *               el de la empresa del trabajo
     * @param ?array $trailer lo mismo
     * @return bool false si no se ha tocado nada porque hay un trabajo en marcha
     */
    public function apply(?array $truck, ?array $trailer = null): bool
    {
        $player = $this->player();
        foreach (['current_job', 'current_bus_job', 'current_car_job'] as $job) {
            if (($player['attributes'][$job] ?? 'null') !== 'null') {
                return false;
            }
        }
        // Una partida sin empresas es la que prepara el programa la primera vez: el juego crea lo demás al empezar
        if ($this->doc->first('company') === null) {
            return false;
        }
        // Las piezas se preparan antes de tocar nada: si el modelo no existe en el juego, la partida se queda como estaba
        $truckParts = $truck === null ? null : new TruckParts($truck['model']);
        $trailerParts = $trailer === null ? null : new TrailerParts($trailer['model']);
        $codes = $truckParts?->complete(array_map(static fn (array $p): string => $p['unit'], array_filter($truck['parts'], static fn (array $p): bool => $p['usable'])));
        $chain = $trailerParts?->chain($trailer['parts']);
        $definition = $trailerParts?->definition($chain);
        $keep = null;
        foreach ($this->list('trucks') as $id) {
            if ($truck !== null && $keep === null && self::plate((string) $this->doc->get($id, 'license_plate')) === self::plate($truck['plate'])) {
                $keep = $id;
            } else {
                $this->removeTruck($id);
            }
        }
        if ($trailer === null) {
            $this->removeTrailers();
        } else {
            $this->putTrailer($trailer, $trailerParts, $chain, $definition);
        }
        if ($truck === null) {
            $this->assign('null');
            $this->write($player['id'], ['my_vehicles_mode' => 'none']);
            return true;
        }
        $id = $keep ?? $this->addTruck();
        $this->accessories($id, $truckParts->units($codes, $truck['paint_color']));
        $this->state($id, $truck, array_sum($truckParts->axles($codes)));
        return true;
    }

    private function state(string $id, array $truck, int $axles): void
    {
        $set = ['odometer' => (string) $truck['odometer_km'], 'license_plate' => '"' . $truck['plate'] . '|spain"'];
        foreach (self::PARTS as $part) {
            $set += self::wear($part, $truck['wear'][$part]);
        }
        $this->write($id, $set + self::wear('wheels', $truck['wear']['wheels'], $axles));
    }

    /** @return array<string, string|list<string>> desgaste de una pieza; con $axles, uno por eje */
    private static function wear(string $attribute, array $wear, ?int $axles = null): array
    {
        $value = static fn (float $w): string|array => $axles === null ? self::number($w) : array_fill(0, $axles, self::number($w));
        return ["{$attribute}_wear" => $value($wear['wear']), "{$attribute}_wear_unfixable" => $value($wear['unfixable'])];
    }

    /** Actualiza el remolque de la web, esté donde esté, o lo deja en la sede si no estaba en la partida. */
    private function putTrailer(array $trailer, TrailerParts $parts, array $chain, array $definition): void
    {
        $ids = [];
        foreach ($this->list('trailers') as $i => $id) {
            if (self::plate((string) $this->doc->get($id, 'license_plate')) === self::plate($trailer['plate']) && count($this->linked($id)) === count($chain)
                && isset($this->list('trailer_defs')[$i])) {
                $ids = $this->linked($id);
                $def = $this->list('trailer_defs')[$i];
                break;
            }
        }
        $this->removeTrailers($ids[0] ?? null);
        if (!$ids) {
            [$ids, $def] = $this->addTrailer(count($chain), $definition);
        }
        $this->write($def, $definition);
        $axles = $parts->axles($chain);
        foreach ($ids as $n => $id) {
            $this->accessories($id, $parts->units($chain[$n], $trailer['paint_color']));
            $this->write($id, ['trailer_definition' => $n === 0 ? $def : 'null', 'odometer' => (string) $trailer['odometer_km'], 'license_plate' => '"' . $trailer['plate'] . '|spain"']
                + self::wear('trailer_body', $trailer['wear']['body']) + self::wear('chassis', $trailer['wear']['chassis'])
                + self::wear('wheels', $trailer['wear']['wheels'], $axles[$n]));
        }
    }

    /** @return array{0:list<string>, 1:string} ids de los remolques enganchados y de su definición */
    private function addTrailer(int $count, array $definition): array
    {
        $ids = [];
        for ($i = 0; $i < $count; $i++) {
            $ids[] = $this->id();
        }
        $model = $this->doc->first('trailer');
        $attributes = $model === null ? self::TRAILER : array_intersect_key(self::TRAILER, $model['attributes']);
        foreach ($ids as $i => $id) {
            $this->doc->add(['class' => 'trailer', 'id' => $id, 'attributes' => ['slave_trailer' => $ids[$i + 1] ?? 'null'] + $attributes]);
        }
        $def = $this->id();
        $this->doc->add(['class' => 'trailer_def', 'id' => $def, 'attributes' => $definition]);
        $log = $this->id();
        $this->doc->add(['class' => 'trailer_utilization_log', 'id' => $log, 'attributes' => ['entries' => '0', 'total_driven_distance_km' => '0',
            'total_transported_cargoes' => '0', 'total_transported_weight' => '0']]);
        $player = $this->player();
        foreach (['trailers' => $ids[0], 'trailer_utilization_logs' => $log, 'trailer_defs' => $def] as $list => $id) {
            $this->doc->set($player['id'], $list, [...$this->list($list), $id]);
        }
        $garage = 'garage.' . $player['attributes']['hq_city'];
        $parked = $this->doc->get($garage, 'trailers');
        $this->write($garage, ['trailers' => [...(is_array($parked) ? $parked : []), $ids[0]]]);
        return [$ids, $def];
    }

    /** El remolque y los que lleva enganchados detrás. @return list<string> */
    private function linked(string $id): array
    {
        $out = [];
        for ($t = $id; $t !== null && $t !== 'null' && $this->doc->byId($t) !== null; $t = $this->doc->get($t, 'slave_trailer')) {
            $out[] = $t;
        }
        return $out;
    }

    /** Camión nuevo en la partida: con el jugador dentro, donde dejó el último que llevaba. */
    private function addTruck(): string
    {
        $player = $this->player();
        $a = $player['attributes'];
        // Los camiones de ocasión que siempre hay en el guardado dicen qué atributos usa esta versión del juego
        $model = $this->doc->first('vehicle');
        $attributes = $model === null ? self::TRUCK : array_intersect_key(self::TRUCK, $model['attributes']);
        $id = $this->id();
        $this->doc->add(['class' => 'vehicle', 'id' => $id, 'attributes' => $attributes]);
        $log = $this->id();
        $this->doc->add(['class' => 'profit_log', 'id' => $log, 'attributes' => ['stats_data' => '0', 'acc_distance_free' => '0', 'acc_distance_on_job' => '0', 'history_age' => '0']]);
        $this->doc->set($player['id'], 'trucks', [...$this->list('trucks'), $id]);
        $this->doc->set($player['id'], 'truck_profit_logs', [...$this->list('truck_profit_logs'), $log]);

        $garage = 'garage.' . $a['hq_city'];
        $places = $this->doc->get($garage, 'vehicles');
        if (is_array($places) && ($free = array_search('null', $places, true)) !== false) {
            $places[$free] = $id;
            $this->doc->set($garage, 'vehicles', $places);
        }
        $this->assign($id);
        $this->write($player['id'], ['my_vehicles_mode' => 'truck', 'assigned_vehicles_mode' => 'truck']);
        $place = $this->doc->get($a['assigned_vehicles'] ?? '', 'stored_vehicle_placement');
        if (is_string($place) && !str_starts_with($place, '(0, 0, 0')) {
            foreach (array_slice($this->list('my_vehicles'), 0, 1) as $slot) {
                $this->write($slot, ['stored_vehicle_placement' => $place]);
            }
        } else {
            // No ha llevado ninguno todavía: que el juego lo ponga en la sede
            $this->write($player['id'], ['schedule_transfer_to_hq' => 'true']);
        }
        return $id;
    }

    /** El vehículo asignado y el primero de los propios son siempre el mismo camión. */
    private function assign(string $id): void
    {
        $a = $this->player()['attributes'];
        foreach (array_filter([$a['assigned_vehicles'] ?? null, ...array_slice($this->list('my_vehicles'), 0, 1)]) as $slot) {
            if ($this->doc->byId($slot) !== null) {
                $this->write($slot, ['vehicle' => $id]);
            }
        }
    }

    private function removeTruck(string $id): void
    {
        $player = $this->player()['id'];
        $trucks = $this->list('trucks');
        $logs = $this->list('truck_profit_logs');
        $i = (int) array_search($id, $trucks, true);
        if (isset($logs[$i])) {
            foreach ((array) ($this->doc->get($logs[$i], 'stats_data') ?? []) as $entry) {
                $this->doc->remove($entry);
            }
            $this->doc->remove($logs[$i]);
        }
        unset($trucks[$i], $logs[$i]);
        $this->doc->set($player, 'trucks', array_values($trucks) ?: '0');
        $this->doc->set($player, 'truck_profit_logs', array_values($logs) ?: '0');
        $this->forget($id);
        $this->accessories($id, []);
        $this->doc->remove($id);
    }

    /** Quita los remolques del jugador, menos $keep. */
    private function removeTrailers(?string $keep = null): void
    {
        $player = $this->player()['id'];
        $lists = ['trailers' => [], 'trailer_utilization_logs' => [], 'trailer_defs' => []];
        foreach ($lists as $name => $_) {
            $lists[$name] = $this->list($name);
        }
        $kept = $keep === null ? false : array_search($keep, $lists['trailers'], true);
        foreach ($lists as $name => $ids) {
            foreach ($ids as $i => $id) {
                if ($i === $kept) {
                    continue;
                }
                foreach ($name === 'trailers' ? $this->linked($id) : [] as $t) {
                    $this->forget($t);
                    $this->accessories($t, []);
                    $this->doc->remove($t);
                }
                foreach ((array) ($name === 'trailer_utilization_logs' ? $this->doc->get($id, 'entries') ?? [] : []) as $entry) {
                    $this->doc->remove($entry);
                }
                $this->doc->remove($id);
            }
            if ($ids) {
                $this->doc->set($player, $name, $kept === false ? '0' : [$ids[$kept]]);
            }
        }
    }

    /** Quita un vehículo de garajes, conductores y vehículos asignados. */
    private function forget(string $id): void
    {
        foreach ($this->doc->unitsOf('garage') as $g) {
            if (is_array($g['attributes']['vehicles'] ?? null) && in_array($id, $g['attributes']['vehicles'], true)) {
                $this->doc->set($g['id'], 'vehicles', array_map(static fn (string $v): string => $v === $id ? 'null' : $v, $g['attributes']['vehicles']));
            }
            if (is_array($g['attributes']['trailers'] ?? null) && in_array($id, $g['attributes']['trailers'], true)) {
                $this->doc->set($g['id'], 'trailers', array_values(array_diff($g['attributes']['trailers'], [$id])) ?: '0');
            }
        }
        foreach ($this->doc->unitsOf('player_vehicles') as $p) {
            if ($p['attributes']['vehicle'] === $id) {
                $this->write($p['id'], ['vehicle' => 'null']);
            }
            if (($p['attributes']['trailer'] ?? null) === $id) {
                $this->write($p['id'], ['trailer' => 'null', 'stored_trailer_placements' => '0', 'stored_trailer_attached' => 'false']);
            }
        }
        foreach ($this->doc->unitsOf('driver_ai') as $d) {
            foreach (['adopted_truck', 'assigned_truck', 'adopted_trailer', 'assigned_trailer'] as $k) {
                if (($d['attributes'][$k] ?? null) === $id) {
                    $this->doc->set($d['id'], $k, 'null');
                }
            }
        }
    }

    /** Cambia todos los accesorios. @param list<array{class:string, attributes:array}> $units */
    private function accessories(string $vehicle, array $units): void
    {
        foreach ((array) ($this->doc->get($vehicle, 'accessories') ?? []) as $old) {
            $this->doc->remove($old);
        }
        $ids = [];
        foreach ($units as $u) {
            $ids[] = $id = $this->id();
            $this->doc->add(['class' => $u['class'], 'id' => $id, 'attributes' => $u['attributes']]);
        }
        $this->doc->set($vehicle, 'accessories', $ids ?: '0');
    }

    private function player(): array
    {
        return $this->doc->first('player') ?? throw new \RuntimeException('El guardado no contiene la unidad player');
    }

    /** @return list<string> */
    private function list(string $attribute): array
    {
        $v = $this->player()['attributes'][$attribute] ?? '0';
        return is_array($v) ? $v : [];
    }

    private function write(string $id, array $values): void
    {
        $has = $this->doc->byId($id)['attributes'];
        foreach ($values as $k => $v) {
            if (array_key_exists($k, $has)) {
                $this->doc->set($id, $k, $v);
            }
        }
    }

    /** Id libre. El juego usa punteros de su memoria, que nunca empiezan por ec0. */
    private function id(): string
    {
        do {
            $id = sprintf('_nameless.ec0.%x', $this->next++);
        } while ($this->doc->byId($id) !== null);
        return $id;
    }

    /** «1234 BCD|spain» → 1234BCD */
    private static function plate(string $plate): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper(strip_tags(explode('|', $plate)[0])));
    }

    private static function number(float $v): string
    {
        return rtrim(rtrim(sprintf('%.6F', max(0.0, min(1.0, $v))), '0'), '.') ?: '0';
    }
}
