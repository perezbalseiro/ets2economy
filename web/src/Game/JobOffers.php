<?php
declare(strict_types=1);

namespace Ets2Economy\Game;

use Ets2Economy\Sii\SiiDocument;

/**
 * Ofertas de carga del guardado. Cada empresa (company.volatile.<empresa>.<ciudad>) tiene varias job_offer_data y la cola de
 * eventos guarda, ordenado por hora, cuándo caduca cada una: al cambiar una oferta hay que mover también su evento.
 */
final class JobOffers
{
    /** El juego marca así una oferta vacía. */
    private const NONE = 'nil';
    /** Minutos de juego que la oferta sigue disponible; se renueva en cada sincronización. */
    private const TTL_MIN = 1440;
    /** Camiones del juego base, de los que presta la empresa en «Trabajo rápido». */
    private const TRUCKS = ['daf_xf_euro6_4x2_b', 'iveco_4x2_a', 'renault_premium_4x2_a', 'scania_streamline_4x2_norm_380', 'volvo_fh2012_4x2_420'];

    public function __construct(private readonly SiiDocument $doc)
    {
    }

    /** ¿Tiene la partida empresas? La que prepara el programa la primera vez no: las crea el juego al empezar. */
    public function known(): bool
    {
        return $this->doc->first('company') !== null;
    }

    /** Vacía todas las ofertas: en el juego solo debe quedar lo que manda la web. */
    public function clear(): void
    {
        foreach ($this->doc->unitsOf('job_offer_data') as $o) {
            if ($o['attributes']['cargo'] !== 'null') {
                $this->write($o['id'], ['target' => '""', 'expiration_time' => self::NONE, 'urgency' => self::NONE, 'shortest_distance_km' => '0',
                    'ferry_time' => '0', 'ferry_price' => '0', 'cargo' => 'null', 'company_truck' => '""', 'trailer_variant' => 'null',
                    'trailer_definition' => 'null', 'units_count' => '0']);
            }
        }
    }

    /**
     * Escribe el trabajo en la primera oferta de su empresa. Si esa empresa no está en la partida (le falta un DLC al jugador),
     * se usa otra de la misma ciudad.
     *
     * @param array{id:int, cargo:string, from_city:string, from_company:string, to_city:string, to_company:string, distance_km:int} $job
     *        ciudades con el código del juego
     * @return ?array{from:string, to:string} empresas usadas; null si la partida no tiene ninguna en esas ciudades
     */
    public function put(array $job): ?array
    {
        $cargo = Freight::cargo($job['cargo']);
        $from = $this->company($job['from_company'], $job['from_city'], true);
        $to = $this->company($job['to_company'], $job['to_city'], false);
        if ($cargo === null || $from === null || $to === null) {
            return null;
        }
        $source = "company.volatile.{$from}.{$job['from_city']}";
        $offer = $this->doc->get($source, 'job_offer')[0];
        [$variant, $definition] = $cargo['trailers'][$job['id'] % count($cargo['trailers'])];
        $expires = (int) $this->economy()['game_time'] + self::TTL_MIN;
        $this->write($offer, [
            'target' => "\"{$to}.{$job['to_city']}\"",
            'expiration_time' => (string) $expires,
            'urgency' => '0',
            'shortest_distance_km' => (string) $job['distance_km'],
            'ferry_time' => '0',
            'ferry_price' => '0',
            'cargo' => "cargo.{$job['cargo']}",
            'company_truck' => '"' . self::TRUCKS[$job['id'] % count(self::TRUCKS)] . '"',
            'trailer_variant' => "trailer.{$variant}",
            'trailer_definition' => "trailer_def.{$definition}",
            'units_count' => (string) $cargo['units'],
            'fill_ratio' => '1',
            'trailer_place' => '0',
        ]);
        foreach ([$source, "company.volatile.{$to}.{$job['to_city']}"] as $id) {
            $this->write($id, ['discovered' => 'true']);
        }
        $this->reschedule($source, $expires);
        return ['from' => $from, 'to' => $to];
    }

    /** La empresa pedida si está en la partida o, si no, otra de la ciudad. */
    private function company(string $wanted, string $city, bool $withOffers): ?string
    {
        $ok = fn (string $c): bool => ($u = $this->doc->byId("company.volatile.{$c}.{$city}")) !== null
            && (!$withOffers || is_array($u['attributes']['job_offer'] ?? null));
        if ($ok($wanted)) {
            return $wanted;
        }
        foreach ($this->doc->unitsOf('company') as $u) {
            [, , $c, $where] = explode('.', $u['id']) + [2 => '', 3 => ''];
            if ($where === $city && $ok($c)) {
                return $c;
            }
        }
        return null;
    }

    /** Pone la hora de caducidad en el evento de la primera oferta de la empresa y recoloca la cola. */
    private function reschedule(string $company, int $time): void
    {
        $queue = $this->doc->byId($this->economy()['event_queue'] ?? '');
        $ids = $queue['attributes']['data'] ?? null;
        if (!is_array($ids)) {
            return;
        }
        $moved = null;
        $times = [];
        foreach ($this->doc->unitsOf('economy_event') as $e) {
            $a = $e['attributes'];
            $times[$e['id']] = $a['time'] === self::NONE ? PHP_INT_MAX : (int) $a['time'];
            if ($a['unit_link'] === $company && $a['param'] === '0') {
                $moved = $e['id'];
            }
        }
        if ($moved === null) {
            return;
        }
        $this->doc->set($moved, 'time', (string) $time);
        $times[$moved] = $time;
        // usort es estable: los demás conservan su orden
        usort($ids, static fn (string $a, string $b): int => ($times[$a] ?? 0) <=> ($times[$b] ?? 0));
        $this->doc->set($queue['id'], 'data', $ids);
    }

    private function economy(): array
    {
        return $this->doc->first('economy')['attributes'];
    }

    /** Cambia solo los atributos que tenga la unidad en esta versión del juego. */
    private function write(string $id, array $values): void
    {
        $has = $this->doc->byId($id)['attributes'];
        foreach ($values as $k => $v) {
            if (array_key_exists($k, $has)) {
                $this->doc->set($id, $k, $v);
            }
        }
    }
}
