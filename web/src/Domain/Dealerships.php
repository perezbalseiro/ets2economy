<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Concesionarios oficiales (una marca en una ciudad, solo vehículos nuevos) y tiendas de segunda mano (una por ciudad).
 * Un vehículo se recoge en su tienda, estando allí, o lo trae una grúa a la ciudad donde está el jugador.
 */
final class Dealerships
{
    /** La grúa cuesta diez veces el gasóleo de ir a por el vehículo. */
    public const TOW_FACTOR = 10;

    private const SELECT = 'SELECT d.*, c.name AS city, c.name_en AS city_en, c.slug AS city_slug, c.lat, c.lon, c.dlc,
                                   co.name AS country, co.name_en AS country_en
                            FROM dealerships d JOIN cities c ON c.code = d.city_code JOIN countries co ON co.code = c.country_code';

    public function __construct(private readonly \PDO $db)
    {
    }

    public static function towCents(int $km): int
    {
        return self::TOW_FACTOR * Economy::fuel($km);
    }

    public function find(string $slug): ?array
    {
        return $this->rows('d.slug = ?', [$slug])[0] ?? null;
    }

    public function official(): array
    {
        return $this->rows("d.kind = 'official'", []);
    }

    /** Concesionarios de una marca. */
    public function ofBrand(string $brandSlug): array
    {
        return $this->rows('d.brand_slug = ?', [$brandSlug]);
    }

    /** Todas las tiendas de segunda mano. */
    public function used(): array
    {
        return $this->rows("d.kind = 'used'", []);
    }

    /** Todas las tiendas de una ciudad. */
    public function inCity(string $city): array
    {
        return $this->rows('d.city_code = ?', [$city]);
    }

    /** Concesionario de la marca más cercano a una ciudad; lleva 'km'. */
    public function nearestOfficial(string $brand, string $city): ?array
    {
        return self::sorted($this->rows('d.brand = ?', [$brand]), $this->point($city))[0] ?? null;
    }

    /** Tienda de segunda mano más cercana a una ciudad; lleva 'km'. */
    public function nearestUsed(string $city): ?array
    {
        return self::sorted($this->used(), $this->point($city))[0] ?? null;
    }

    /** Las mismas tiendas, de la más cercana a la más lejana, con 'km' desde la ciudad dada (0 = está en ella). */
    public static function sorted(array $shops, array $from): array
    {
        foreach ($shops as &$s) {
            $s['km'] = $s['city_code'] === $from['code'] ? 0 : Geo::between($from, $s);
        }
        unset($s);
        usort($shops, static fn (array $a, array $b): int => $a['km'] <=> $b['km'] ?: strcmp($a['slug'], $b['slug']));
        return $shops;
    }

    /**
     * Cómo llega un vehículo de la ciudad $from al jugador: gratis si está allí y, si no, en grúa.
     *
     * @return int lo que cobra la grúa, en céntimos (0 = se recoge en persona)
     * @throws GameError si no está allí y no ha pedido la grúa
     */
    public function delivery(array $player, string $from, string $delivery): int
    {
        if ($from === $player['current_city']) {
            return 0;
        }
        if ($delivery !== 'tow') {
            throw new GameError('err.shop_far');
        }
        return $this->towBetween($from, $player['current_city']);
    }

    /** Punto de la ciudad donde está un jugador (fila de Players::byUser), para sorted(). */
    public static function where(array $player): array
    {
        return ['code' => $player['current_city'], 'lat' => $player['city_lat'], 'lon' => $player['city_lon']];
    }

    /** Lo que cobraría la grúa a un jugador por algo que está en una ciudad con lat y lon; 0 si está en ella. */
    public static function towTo(array $player, string $city, array $point): int
    {
        return $city === $player['current_city'] ? 0 : self::towCents(Geo::between(self::where($player), $point));
    }

    /** Precio de la grúa entre dos ciudades. */
    public function towBetween(string $from, string $to): int
    {
        return $from === $to ? 0 : self::towCents(Geo::between($this->point($from), $this->point($to)));
    }

    private function point(string $city): array
    {
        $q = $this->db->prepare('SELECT code, lat, lon FROM cities WHERE code = ?');
        $q->execute([$city]);
        return $q->fetch() ?: throw new GameError('err.city_unknown');
    }

    private function rows(string $where, array $args): array
    {
        $q = $this->db->prepare(self::SELECT . " WHERE {$where} ORDER BY d.slug");
        $q->execute($args);
        return $q->fetchAll();
    }
}
