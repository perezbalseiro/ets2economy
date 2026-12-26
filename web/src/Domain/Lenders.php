<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Las cinco financieras que alquilan los vehículos del sistema. Aquí están sus condiciones y a quién aceptan; el contrato, una vez
 * firmado, lo lleva Rentals. Sus nombres, lemas y textos están en lang/*.lenders.php y sus colores en app.css (firm--código).
 *
 * El alquiler mensual es una parte del precio del vehículo (price_bp) más el interés anual repartido en 12 meses (rate_bp).
 */
final class Lenders
{
    /**
     * city: sede. price_bp y rate_bp: puntos básicos (115 = 1,15 %). deposit: fianza en meses. term: permanencia en meses.
     * exit: % de los meses que falten si se devuelve antes. late: % de recargo al mes sobre lo que se debe. seize: meses sin pagar con
     * los que lo retira. km y km_cents: kilómetros incluidos al mes y céntimos por cada uno de más. stock: qué alquila (any, new, used).
     * max_km: tope de los usados. deliveries, reputation, reserve (meses de alquiler que deben quedar en la cuenta tras firmar) y clean
     * (sin impagos en 12 meses): requisitos. max: contratos a la vez.
     */
    public const ALL = [
        'cierzo' => ['name' => 'Cierzo Renting', 'city' => 'zaragoza', 'price_bp' => 115, 'rate_bp' => 790, 'deposit' => 0, 'term' => 1, 'exit' => 0,
            'late' => 10, 'seize' => 2, 'km' => 5000, 'km_cents' => 6, 'stock' => 'any', 'max_km' => null,
            'deliveries' => 0, 'reputation' => null, 'reserve' => 0, 'clean' => false, 'max' => 2],
        'polder' => ['name' => 'Polder Lease', 'city' => 'rotterdam', 'price_bp' => 100, 'rate_bp' => 650, 'deposit' => 1, 'term' => 1, 'exit' => 0,
            'late' => 8, 'seize' => 2, 'km' => 3000, 'km_cents' => 9, 'stock' => 'any', 'max_km' => 600000,
            'deliveries' => 5, 'reputation' => 0, 'reserve' => 0, 'clean' => true, 'max' => 4],
        'pyra' => ['name' => 'Flota Pyra', 'city' => 'poznan', 'price_bp' => 75, 'rate_bp' => 890, 'deposit' => 1, 'term' => 3, 'exit' => 25,
            'late' => 3, 'seize' => 4, 'km' => 6000, 'km_cents' => 4, 'stock' => 'used', 'max_km' => 900000,
            'deliveries' => 3, 'reputation' => null, 'reserve' => 0, 'clean' => false, 'max' => 3],
        'navigli' => ['name' => 'Navigli Finanziaria', 'city' => 'milano', 'price_bp' => 95, 'rate_bp' => 490, 'deposit' => 2, 'term' => 6, 'exit' => 40,
            'late' => 6, 'seize' => 3, 'km' => 8000, 'km_cents' => 8, 'stock' => 'new', 'max_km' => null,
            'deliveries' => 20, 'reputation' => 10, 'reserve' => 1, 'clean' => true, 'max' => 4],
        'hansekontor' => ['name' => 'Hansekontor Leasing', 'city' => 'hamburg', 'price_bp' => 85, 'rate_bp' => 390, 'deposit' => 3, 'term' => 12, 'exit' => 50,
            'late' => 12, 'seize' => 2, 'km' => 5000, 'km_cents' => 10, 'stock' => 'any', 'max_km' => 300000,
            'deliveries' => 40, 'reputation' => 25, 'reserve' => 3, 'clean' => true, 'max' => 10],
    ];
    /** Alquiler mínimo al mes. */
    public const MIN_CENTS = 25000;
    /** Meses que un impago cierra la puerta de las que piden historial limpio. */
    public const MEMORY_MONTHS = 12;

    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger)
    {
    }

    /** Oferta de una financiera por un vehículo de ese precio: alquiler, parte de intereses, fianza y lo que se paga al firmar. */
    public static function offer(string $code, int $priceCents): array
    {
        $l = self::ALL[$code] ?? throw new GameError('err.lender_unknown');
        $rent = max(self::MIN_CENTS, (int) round($priceCents * ($l['price_bp'] / 10000 + $l['rate_bp'] / 120000) / 100) * 100);
        $deposit = $rent * $l['deposit'];
        return ['lender' => $code, 'rent' => $rent, 'interest' => min($rent, (int) round($priceCents * $l['rate_bp'] / 12000000) * 100),
            'deposit' => $deposit, 'today' => $rent + $deposit, 'terms' => array_intersect_key($l, array_flip(['term', 'exit', 'late', 'seize', 'km', 'km_cents']))];
    }

    /** Por qué una financiera no alquila ese vehículo a nadie; null si lo alquila. */
    private static function refuses(array $l, array $asset): ?string
    {
        return match (true) {
            $l['stock'] === 'new' && $asset['used'] => 'only_new',
            $l['stock'] === 'used' && !$asset['used'] => 'only_used',
            $l['max_km'] !== null && $asset['km'] > $l['max_km'] => 'km',
            default => null,
        };
    }

    /** El alquiler más barato que se ofrece por un vehículo, cumpliendo los requisitos. */
    public static function from(int $priceCents, bool $used, int $km): int
    {
        $rents = [];
        foreach (self::ALL as $code => $l) {
            if (self::refuses($l, ['used' => $used, 'km' => $km]) === null) {
                $rents[] = self::offer($code, $priceCents)['rent'];
            }
        }
        return min($rents);
    }

    /**
     * Motivos por los que se deniega el alquiler (vacío = aceptado).
     * @param array $facts ver facts()
     * @return list<string>
     */
    public static function reasons(string $code, array $asset, array $facts): array
    {
        $l = self::ALL[$code];
        $o = self::offer($code, $asset['price']);
        return array_values(array_filter([
            self::refuses($l, $asset),
            $facts['debt'] > 0 ? 'debt' : null,
            $l['clean'] && !$facts['clean'] ? 'clean' : null,
            $facts['deliveries'] < $l['deliveries'] ? 'deliveries' : null,
            $l['reputation'] !== null && $facts['reputation'] < $l['reputation'] ? 'reputation' : null,
            ($facts['contracts'][$code] ?? 0) >= $l['max'] ? 'max' : null,
            $facts['cash'] < $o['today'] + $l['reserve'] * $o['rent'] ? 'cash' : null,
        ]));
    }

    /** Lo que miran las financieras de un jugador. */
    public function facts(array $player): array
    {
        $id = (int) $player['id'];
        $q = $this->db->prepare("SELECT COALESCE(SUM(debt_cents), 0) AS debt, COALESCE(SUM(status = 'unpaid' AND ended_game_min >= ?), 0) AS unpaid
                                 FROM rentals WHERE renter_player_id = ? AND lender IS NOT NULL");
        $q->execute([max(0, (int) $player['game_time_min'] - self::MEMORY_MONTHS * Economy::MONTH_MIN), $id]);
        $r = $q->fetch();
        $q = $this->db->prepare("SELECT lender, COUNT(*) FROM rentals WHERE renter_player_id = ? AND lender IS NOT NULL AND status = 'active' GROUP BY lender");
        $q->execute([$id]);
        $contracts = $q->fetchAll(\PDO::FETCH_KEY_PAIR);
        $bank = (new Loans($this->db, $this->ledger))->history($player);
        return ['debt' => (int) $r['debt'], 'clean' => (int) $r['unpaid'] === 0 && $bank['overdue'] === 0 && $bank['seized'] === 0,
            'deliveries' => (int) $player['deliveries'], 'reputation' => (int) $player['reputation'], 'contracts' => $contracts,
            'cash' => $this->ledger->balance($this->ledger->account('player', $id, 'cash'))];
    }

    /** Lo que se quiere alquilar: configuración nueva ('config') o usado del sistema ('listing'). @throws GameError */
    public function asset(string $type, int $id): array
    {
        if ($type === 'listing') {
            (new VehicleMarket($this->db, $this->ledger))->listings('system', id: $id) ?: throw new GameError('err.listing_gone');
        }
        return (new Loans($this->db, $this->ledger))->asset($type, $id);
    }

    /** Oferta aceptada, lista para firmar. Va dentro de la transacción de quien llama. @throws GameError si la financiera no lo acepta */
    public function approve(array $player, string $code, array $asset): array
    {
        $offer = self::offer($code, $asset['price']);
        // Con la cuenta bloqueada no se firman dos contratos con el mismo dinero
        $this->ledger->balanceForUpdate($this->ledger->account('player', (int) $player['id'], 'cash'));
        if (self::reasons($code, $asset, $this->facts($player))) {
            throw new GameError('err.lender_denied');
        }
        return $offer;
    }
}
