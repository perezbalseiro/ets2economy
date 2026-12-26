<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Mercado de vehículos.
 * - Nuevos: los concesionarios oficiales de cada marca venden las configuraciones del juego al precio de catálogo.
 * - Usados del sistema: cada tienda de segunda mano repone los suyos y recibe los que se recompran a los jugadores cerca de ella.
 * - Recompra: el concesionario oficial paga siempre menos que el valor a nuevo, y menos cuantos más kilómetros y desgaste.
 * - Entre jugadores: anuncios con el precio que quiera el vendedor, en venta, en alquiler o las dos cosas.
 * - Alquiler: lo que vende el concesionario se alquila a través de una financiera (Lenders). Los contratos los lleva Rentals.
 * - Entrega: hay que recogerlo donde está ($delivery = 'pickup') o pagar una grúa ('tow'). Las tiendas las lleva Dealerships.
 * Todo el dinero pasa por el libro contable (Ledger).
 */
final class VehicleMarket
{
    /** Valor residual máximo al salir del concesionario (pierde un 15 % nada más comprarlo). */
    public const RESIDUAL_MAX = 0.85;
    /** Kilómetros en los que el valor cae a 1/e (≈37 %) del residual máximo. */
    public const KM_SCALE = 600000;
    /** Valor mínimo: el de la chatarra y las piezas. */
    public const RESIDUAL_MIN = 0.08;
    /** Margen del concesionario al revender un usado. */
    public const DEALER_MARGIN = 1.25;
    /** Usados que cada tienda de segunda mano intenta tener a la venta. */
    public const SHOP_STOCK = 6;
    /** Límites de precio de un anuncio entre jugadores. */
    public const PRIVATE_MIN_CENTS = 100;
    public const PRIVATE_MAX_CENTS = 1000000000;

    private VehicleCatalog $catalog;
    private VehicleState $state;
    private Dealerships $shops;

    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger)
    {
        $this->catalog = new VehicleCatalog($db);
        $this->state = new VehicleState($db);
        $this->shops = new Dealerships($db);
    }

    // ------------------------------------------------------------------ valoración

    /** Fracción del valor a nuevo que conserva un vehículo según sus km y su desgaste medio (0..1). */
    public static function residual(int $km, float $wear = 0.0): float
    {
        $r = self::RESIDUAL_MAX * exp(-max(0, $km) / self::KM_SCALE) * (1 - 0.5 * min(1.0, max(0.0, $wear)));
        return max(self::RESIDUAL_MIN, $r);
    }

    /** Lo que paga el concesionario oficial: siempre menos que el valor a nuevo. */
    public static function dealerOffer(int $newValueCents, int $km, float $wear = 0.0): int
    {
        return (int) floor($newValueCents * self::residual($km, $wear));
    }

    /** Precio de venta de un usado en el concesionario (con su margen, nunca por encima del 95 % del nuevo). */
    public static function dealerPrice(int $newValueCents, int $km, float $wear = 0.0): int
    {
        $p = (int) round($newValueCents * self::residual($km, $wear) * self::DEALER_MARGIN / 100) * 100;
        return min($p, (int) floor($newValueCents * 0.95));
    }

    /** Desgaste medio de sus piezas. */
    public static function wear(array $v): float
    {
        $wear = array_column(VehicleState::wear($v), 'wear');
        return array_sum($wear) / count($wear);
    }

    // ------------------------------------------------------------------ consultas

    /** Los anuncios del concesionario no guardan alquiler: es el de la financiera más barata. */
    private static function withRent(array $l): array
    {
        if ($l['seller_type'] === 'system') {
            $l['rent_cents'] = Lenders::from((int) $l['price_cents'], true, (int) $l['odometer_km']);
        }
        return $l;
    }

    /** Anuncios activos. $seller: 'system' (concesionario) o 'private' (jugadores y empresas). */
    public function listings(?string $seller = null, ?string $kind = null, ?string $city = null, int $limit = 200, ?int $id = null): array
    {
        $where = ["l.status = 'active'"];
        $args = [];
        if ($id !== null) {
            $where[] = 'l.id = ?';
            $args[] = $id;
        }
        if ($seller === 'system') {
            $where[] = "l.seller_type = 'system'";
        } elseif ($seller === 'private') {
            $where[] = "l.seller_type IN ('player','company')";
        }
        if ($kind) {
            $where[] = 've.kind = ?';
            $args[] = $kind;
        }
        if ($city) {
            $where[] = 'l.city_code = ?';
            $args[] = $city;
        }
        $q = $this->db->prepare(
            "SELECT l.*, ve.kind, ve.model, ve.model_code, ve.plate, ve.odometer_km, ve.new_value_cents,
                    ve.wear_engine, ve.wear_transmission, ve.wear_cabin, ve.wear_body, ve.wear_chassis, ve.wear_wheels,
                    m.name AS model_name, m.name_en AS model_name_en, m.slug AS model_slug, m.dlc,
                    c.name AS city, c.name_en AS city_en, c.slug AS city_slug, c.lat, c.lon,
                    COALESCE(u.display_name, co.name) AS seller_name
             FROM vehicle_listings l JOIN vehicles ve ON ve.id = l.vehicle_id JOIN cities c ON c.code = l.city_code
             LEFT JOIN vehicle_models m ON m.code = ve.model_code
             LEFT JOIN players p ON l.seller_type = 'player' AND p.id = l.seller_id LEFT JOIN users u ON u.id = p.user_id
             LEFT JOIN companies co ON l.seller_type = 'company' AND co.id = l.seller_id
             WHERE " . implode(' AND ', $where) . ' ORDER BY ve.kind, l.price_cents IS NULL, l.price_cents, l.rent_cents LIMIT ' . max(1, min(500, $limit))
        );
        $q->execute($args);
        return array_map(self::withRent(...), $q->fetchAll());
    }

    /** Vehículos de un jugador, los suyos y los que alquila, con su anuncio activo si lo tiene y la oferta del concesionario. */
    public function fleet(int $playerId): array
    {
        $q = $this->db->prepare(
            "SELECT ve.*, m.name AS model_name, m.name_en AS model_name_en, m.slug AS model_slug,
                    c.name AS city, c.name_en AS city_en, c.lat, c.lon, l.id AS listing_id, l.price_cents AS listing_price, l.rent_cents AS listing_rent,
                    r.id AS rental_id, r.rent_cents, r.paid_until_game_min, r.notice, r.lender, r.terms, r.deposit_cents, r.debt_cents, r.missed,
                    r.started_game_min, r.billed_km, ru.display_name AS renter_name,
                    COALESCE(ou.display_name, oc.name) AS owner_name
             FROM vehicles ve LEFT JOIN vehicle_models m ON m.code = ve.model_code LEFT JOIN cities c ON c.code = ve.garage_city
             LEFT JOIN vehicle_listings l ON l.vehicle_id = ve.id AND l.status = 'active'
             LEFT JOIN rentals r ON r.asset = 'vehicle' AND r.asset_id = ve.id AND r.status = 'active'
             LEFT JOIN players rp ON rp.id = r.renter_player_id LEFT JOIN users ru ON ru.id = rp.user_id
             LEFT JOIN players op ON ve.owner_type = 'player' AND op.id = ve.owner_id LEFT JOIN users ou ON ou.id = op.user_id
             LEFT JOIN companies oc ON ve.owner_type = 'company' AND oc.id = ve.owner_id
             WHERE (ve.owner_type = 'player' AND ve.owner_id = ?) OR ve.renter_player_id = ? ORDER BY ve.kind, ve.id"
        );
        $q->execute([$playerId, $playerId]);
        $rows = $q->fetchAll();
        foreach ($rows as &$r) {
            $r['dealer_offer'] = self::dealerOffer((int) $r['new_value_cents'], (int) $r['odometer_km'], self::wear($r));
        }
        return $rows;
    }

    public function vehicle(int $id): ?array
    {
        $q = $this->db->prepare(
            'SELECT ve.*, m.name AS model_name, m.name_en AS model_name_en, m.slug AS model_slug, m.dlc,
                    c.name AS city, c.name_en AS city_en
             FROM vehicles ve LEFT JOIN vehicle_models m ON m.code = ve.model_code LEFT JOIN cities c ON c.code = ve.garage_city
             WHERE ve.id = ?'
        );
        $q->execute([$id]);
        return $q->fetch() ?: null;
    }

    /** Cambios de dueño, del último al primero. */
    public function transfers(int $id): array
    {
        $q = $this->db->prepare('SELECT * FROM vehicle_transfers WHERE vehicle_id = ? ORDER BY id DESC');
        $q->execute([$id]);
        return $q->fetchAll();
    }

    /** @return array<string, array> pieza montada por hueco */
    public function installed(int $vehicleId): array
    {
        $q = $this->db->prepare('SELECT ip.slot, p.* FROM vehicle_installed_parts ip JOIN vehicle_parts p ON p.id = ip.part_id WHERE ip.vehicle_id = ?');
        $q->execute([$vehicleId]);
        $out = [];
        foreach ($q->fetchAll() as $r) {
            $out[$r['slot']] = $r;
        }
        uksort($out, [VehicleCatalog::class, 'compareSlots']);
        return $out;
    }

    // ------------------------------------------------------------------ acciones del jugador

    /** Compra un vehículo nuevo en el concesionario de su marca: en la ciudad donde está el jugador o, en grúa, desde el más cercano. */
    public function buyNew(array $player, int $configId, string $delivery = 'pickup'): int
    {
        return $this->takeNew($player, $configId, null, $delivery);
    }

    /** Lo alquila nuevo a una financiera. Al acabar el alquiler, el concesionario lo vende como usado. */
    public function rentNew(array $player, int $configId, string $lender, string $delivery = 'pickup'): int
    {
        return $this->takeNew($player, $configId, $lender, $delivery);
    }

    private function takeNew(array $player, int $configId, ?string $lender, string $delivery): int
    {
        $cfg = $this->catalog->config($configId) ?? throw new GameError('err.vehicle_unknown');
        $model = $this->catalog->model($cfg['model_code']) ?? throw new GameError('err.vehicle_unknown');
        if (!$model['sold_new']) {
            throw new GameError('err.vehicle_not_new');
        }
        $this->checkDlc($player, $model['dlc']);
        $this->checkDlc($player, $cfg['dlc']);
        $price = (int) $cfg['price_cents'];
        $shop = $this->shops->nearestOfficial($model['brand'], $player['current_city']) ?? throw new GameError('err.vehicle_not_new');
        $tow = $this->shops->delivery($player, $shop['city_code'], $delivery);
        return $this->tx(function () use ($player, $cfg, $model, $price, $lender, $tow) {
            $this->checkRoom($player, $model['kind']);
            $rent = $lender === null ? null
                : (new Lenders($this->db, $this->ledger))->approve($player, $lender, ['price' => $price, 'used' => false, 'km' => 0]);
            $cash = $this->ledger->account('player', (int) $player['id'], 'cash');
            if (!$rent && $this->ledger->balanceForUpdate($cash) < $price) {
                throw new GameError('err.no_money');
            }
            $id = $this->create($model, $cfg['part_rows'], $rent ? 'dealer' : 'player', $rent ? null : (int) $player['id'], $player['current_city'],
                'new', 0, 0.0, (int) $player['game_time_min']);
            if ($rent) {
                (new Rentals($this->db, $this->ledger))->start($player, 'vehicle', $id, $rent['rent'], $rent);
                $this->chargeTow($player, $id, $tow);
                return $id;
            }
            $this->db->prepare('UPDATE vehicles SET purchase_price_cents = ? WHERE id = ?')->execute([$price, $id]);
            $this->ledger->post($this->label($id), [$cash => -$price, $this->dealerAccount() => $price], 'vehicle_new', $id,
                (int) $player['game_time_min']);
            $this->transfer($id, 'new', 'dealer', null, 'player', (int) $player['id'], $price, 0);
            $this->chargeTow($player, $id, $tow);
            $this->state->adopt((int) $player['id'], $id);
            return $id;
        });
    }

    /** Compra un anuncio (de una tienda de segunda mano o de otro jugador). El vehículo se recoge en la ciudad del anuncio o llega en grúa. */
    public function buyListing(array $player, int $listingId, string $delivery = 'pickup'): int
    {
        return $this->tx(function () use ($player, $listingId, $delivery) {
            $l = $this->lockListing($player, $listingId);
            $price = (int) ($l['price_cents'] ?? throw new GameError('err.listing_gone'));
            $tow = $this->shops->delivery($player, $l['city_code'], $delivery);
            $cash = $this->ledger->account('player', (int) $player['id'], 'cash');
            if ($this->ledger->balanceForUpdate($cash) < $price) {
                throw new GameError('err.no_money');
            }
            $private = $l['seller_type'] !== 'system';
            $to = $private ? $this->ledger->account($l['seller_type'], (int) $l['seller_id'], 'cash') : $this->dealerAccount();
            $vid = (int) $l['vehicle_id'];
            $this->ledger->post($this->label($vid), [$cash => -$price, $to => $price], $private ? 'vehicle_private' : 'vehicle_used', $vid,
                (int) $player['game_time_min']);
            $this->closeListing($listingId, 'sold', (int) $player['id']);
            $this->db->prepare("UPDATE vehicles SET owner_type = 'player', owner_id = ?, purchase_price_cents = ?,
                                acquisition = 'used' WHERE id = ?")->execute([$player['id'], $price, $vid]);
            $this->transfer($vid, $private ? 'private' : 'dealer_used', $private ? $l['seller_type'] : 'dealer',
                $private ? (int) $l['seller_id'] : null, 'player', (int) $player['id'], $price, (int) $l['odometer_km']);
            $this->arrive($player, $vid, $tow);
            $this->state->adopt((int) $player['id'], $vid);
            return $vid;
        });
    }

    /** Alquila el vehículo de otro jugador o, con una financiera, un usado del concesionario. */
    public function rentListing(array $player, int $listingId, ?string $lender = null, string $delivery = 'pickup'): int
    {
        return $this->tx(function () use ($player, $listingId, $lender, $delivery) {
            $l = $this->lockListing($player, $listingId);
            $offer = null;
            if ($l['seller_type'] === 'system') {
                $offer = (new Lenders($this->db, $this->ledger))->approve($player, $lender ?? throw new GameError('err.lender_unknown'),
                    ['price' => (int) $l['price_cents'], 'used' => true, 'km' => (int) $l['odometer_km']]);
            }
            $rent = (int) ($offer['rent'] ?? $l['rent_cents'] ?? throw new GameError('err.listing_gone'));
            $tow = $this->shops->delivery($player, $l['city_code'], $delivery);
            $this->closeListing($listingId, 'rented', (int) $player['id']);
            $this->arrive($player, (int) $l['vehicle_id'], $tow);
            (new Rentals($this->db, $this->ledger))->start($player, 'vehicle', (int) $l['vehicle_id'], $rent, $offer);
            return (int) $l['vehicle_id'];
        });
    }

    /** Una grúa trae un vehículo que ya usa el jugador (suyo o alquilado) a la ciudad donde está. Devuelve lo que cuesta. */
    public function tow(array $player, int $vehicleId): int
    {
        return $this->tx(function () use ($player, $vehicleId) {
            $q = $this->db->prepare('SELECT * FROM vehicles WHERE id = ? FOR UPDATE');
            $q->execute([$vehicleId]);
            $v = $q->fetch();
            $id = (int) $player['id'];
            if (!$v || ($v['renter_player_id'] === null ? $v['owner_type'] !== 'player' || (int) $v['owner_id'] !== $id : (int) $v['renter_player_id'] !== $id)) {
                throw new GameError('err.vehicle_not_yours');
            }
            if ($v['garage_city'] === null || $v['garage_city'] === $player['current_city']) {
                throw new GameError('err.tow_here');
            }
            $q = $this->db->prepare("SELECT 1 FROM vehicle_listings WHERE vehicle_id = ? AND status = 'active'");
            $q->execute([$vehicleId]);
            if ($q->fetchColumn()) {
                throw new GameError('err.vehicle_listed');
            }
            $cost = $this->shops->towBetween($v['garage_city'], $player['current_city']);
            $this->arrive($player, $vehicleId, $cost);
            return $cost;
        });
    }

    /** El vehículo queda donde está el jugador; si lo ha traído una grúa, la paga. */
    private function arrive(array $player, int $vehicleId, int $towCents): void
    {
        $this->db->prepare('UPDATE vehicles SET garage_city = ? WHERE id = ?')->execute([$player['current_city'], $vehicleId]);
        $this->chargeTow($player, $vehicleId, $towCents);
    }

    private function chargeTow(array $player, int $vehicleId, int $cents): void
    {
        if ($cents === 0) {
            return;
        }
        $cash = $this->ledger->account('player', (int) $player['id'], 'cash');
        if ($this->ledger->balanceForUpdate($cash) < $cents) {
            throw new GameError('err.no_money_tow');
        }
        $this->ledger->post($this->label($vehicleId), [$cash => -$cents, $this->ledger->account('system', null, 'transport') => $cents], 'vehicle_tow',
            $vehicleId, (int) $player['game_time_min']);
    }

    /** Anuncio activo, bloqueado, que este jugador puede comprar o alquilar. */
    private function lockListing(array $player, int $listingId): array
    {
        $q = $this->db->prepare("SELECT l.*, ve.kind, ve.model_code, ve.odometer_km FROM vehicle_listings l JOIN vehicles ve ON ve.id = l.vehicle_id
                                 WHERE l.id = ? AND l.status = 'active' FOR UPDATE");
        $q->execute([$listingId]);
        $l = $q->fetch() ?: throw new GameError('err.listing_gone');
        if ($l['seller_type'] === 'player' && (int) $l['seller_id'] === (int) $player['id']) {
            throw new GameError('err.listing_own');
        }
        $model = $l['model_code'] ? $this->catalog->model($l['model_code']) : null;
        $this->checkDlc($player, $model['dlc'] ?? null);
        $this->checkRoom($player, $l['kind']);
        return $l;
    }

    private function closeListing(int $id, string $status, int $buyer): void
    {
        $this->db->prepare("UPDATE vehicle_listings SET status = ?, buyer_type = 'player', buyer_id = ?, closed_at = NOW() WHERE id = ?")
            ->execute([$status, $buyer, $id]);
    }

    /** Los camiones necesitan plaza de garaje; los remolques, no. */
    private function checkRoom(array $player, string $kind): void
    {
        if ($kind === 'truck') {
            (new Garages($this->db, $this->ledger))->checkRoom((int) $player['id']);
        }
    }

    /** Vende el vehículo al concesionario oficial, que lo pone a la venta como usado. Devuelve lo cobrado. */
    public function sellToDealer(array $player, int $vehicleId): int
    {
        return $this->tx(function () use ($player, $vehicleId) {
            $v = $this->own($player, $vehicleId, true);
            $this->state->release($vehicleId);
            $offer = self::dealerOffer((int) $v['new_value_cents'], (int) $v['odometer_km'], self::wear($v));
            if ($offer <= 0) {
                throw new GameError('err.vehicle_no_value');
            }
            $now = (int) $player['game_time_min'];
            $cash = $this->ledger->account('player', (int) $player['id'], 'cash');
            $balance = $this->ledger->balanceForUpdate($cash);
            $this->ledger->post($this->label($vehicleId), [$this->dealerAccount() => -$offer, $cash => $offer], 'vehicle_buyback', $vehicleId, $now);
            // Si está financiado, el préstamo se cancela con lo cobrado (y con la caja si no llega)
            $loans = new Loans($this->db, $this->ledger);
            if ($loan = $loans->onVehicle($vehicleId)) {
                if ($balance + $offer < $loans->payoff($loan, $now)['total']) {
                    throw new GameError('err.loan_sale_short');
                }
                $loans->settle($loan, $cash, $now);
            }
            $this->toDealer($v, 'dealer_buyback', (int) $player['id'], $offer);
            $this->putInDealerStock($vehicleId);
            return $offer;
        });
    }

    /**
     * El banco embarga el vehículo de un jugador y el concesionario se lo queda. Si lo tiene alquilado otro, este termina el mes pagado
     * antes de que salga a la venta. Devuelve lo que paga el concesionario; el apunte es de quien llama.
     */
    public function repossess(int $vehicleId, int $playerId): int
    {
        $q = $this->db->prepare('SELECT * FROM vehicles WHERE id = ? FOR UPDATE');
        $q->execute([$vehicleId]);
        $v = $q->fetch();
        if ($v['renter_player_id'] === null) {
            $this->state->release($vehicleId);
        }
        $value = self::dealerOffer((int) $v['new_value_cents'], (int) $v['odometer_km'], self::wear($v));
        $this->db->prepare("UPDATE vehicle_listings SET status = 'withdrawn', closed_at = NOW() WHERE vehicle_id = ? AND status = 'active'")
            ->execute([$vehicleId]);
        $this->toDealer($v, 'bank', $playerId, $value);
        if (!(new Rentals($this->db, $this->ledger))->repossessed($vehicleId)) {
            $this->putInDealerStock($vehicleId);
        }
        return $value;
    }

    /** El concesionario pasa a ser el dueño. */
    private function toDealer(array $v, string $kind, int $playerId, int $paid): void
    {
        $this->db->prepare("UPDATE vehicles SET owner_type = 'dealer', owner_id = NULL WHERE id = ?")->execute([$v['id']]);
        $this->transfer((int) $v['id'], $kind, 'player', $playerId, 'dealer', null, $paid, (int) $v['odometer_km']);
    }

    /** Pone a la venta un vehículo que ya es del sistema, en la tienda de segunda mano más cercana. */
    public function putInDealerStock(int $vehicleId): void
    {
        $v = $this->vehicle($vehicleId);
        $city = ($v['garage_city'] !== null ? $this->shops->nearestUsed($v['garage_city']) : $this->shops->used()[0])['city_code'];
        $this->db->prepare('UPDATE vehicles SET garage_city = ? WHERE id = ?')->execute([$city, $vehicleId]);
        $this->db->prepare("INSERT INTO vehicle_listings (vehicle_id, seller_type, city_code, price_cents) VALUES (?, 'system', ?, ?)")
            ->execute([$vehicleId, $city, self::dealerPrice((int) $v['new_value_cents'], (int) $v['odometer_km'], self::wear($v))]);
    }

    /**
     * Precios de un anuncio entre jugadores: venta, alquiler al mes o los dos. 0 = no.
     *
     * @return array{0:?int, 1:?int}
     */
    public static function askingPrices(int $saleCents, int $rentCents): array
    {
        if ($saleCents === 0 && $rentCents === 0) {
            throw new GameError('err.listing_empty');
        }
        foreach ([$saleCents, $rentCents] as $c) {
            if ($c !== 0 && ($c < self::PRIVATE_MIN_CENTS || $c > self::PRIVATE_MAX_CENTS)) {
                throw new GameError('err.listing_price');
            }
        }
        return [$saleCents ?: null, $rentCents ?: null];
    }

    public static function cleanText(string $s): ?string
    {
        $s = trim(preg_replace('/\s+/u', ' ', strip_tags($s)) ?? '');
        return $s === '' ? null : mb_substr($s, 0, 500);
    }

    /** Publica el vehículo en el mercado entre jugadores: en venta, en alquiler o las dos cosas (0 = no). */
    public function listPrivate(array $player, int $vehicleId, int $priceCents, string $description = '', int $rentCents = 0): int
    {
        [$sale, $rent] = self::askingPrices($priceCents, $rentCents);
        return $this->tx(function () use ($player, $vehicleId, $sale, $rent, $description) {
            $v = $this->own($player, $vehicleId, true);
            if ($sale !== null && (new Loans($this->db, $this->ledger))->onVehicle($vehicleId)) {
                throw new GameError('err.loan_lien');
            }
            $this->state->release($vehicleId);
            $this->db->prepare('INSERT INTO vehicle_listings (vehicle_id, seller_type, seller_id, city_code, price_cents, rent_cents, description)
                                VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$vehicleId, 'player', $player['id'], $v['garage_city'] ?? $player['current_city'], $sale, $rent, self::cleanText($description)]);
            return (int) $this->db->lastInsertId();
        });
    }

    public function withdraw(array $player, int $listingId): void
    {
        $q = $this->db->prepare("UPDATE vehicle_listings SET status = 'withdrawn', closed_at = NOW()
                                 WHERE id = ? AND seller_type = 'player' AND seller_id = ? AND status = 'active'");
        $q->execute([$listingId, $player['id']]);
        if ($q->rowCount() === 0) {
            throw new GameError('err.listing_gone');
        }
    }

    // ------------------------------------------------------------------ concesionario

    /** Repone los usados de una tienda de segunda mano hasta SHOP_STOCK. Se llama al abrir su página; así no hace falta una tarea programada. */
    public function restock(string $city): int
    {
        $q = $this->db->prepare("SELECT COUNT(*) FROM vehicle_listings WHERE seller_type = 'system' AND status = 'active' AND city_code = ?");
        $q->execute([$city]);
        $n = self::SHOP_STOCK - (int) $q->fetchColumn();
        if ($n <= 0) {
            return 0;
        }
        $configs = $this->db->query(
            "SELECT c.id, c.model_code, m.kind FROM vehicle_configs c JOIN vehicle_models m ON m.code = c.model_code WHERE m.kind IN ('truck','trailer')"
        )->fetchAll();
        if (!$configs) {
            return 0;
        }
        for ($i = 0; $i < $n; $i++) {
            // 7 de cada 10 son tractoras
            $kind = random_int(1, 10) <= 7 ? 'truck' : 'trailer';
            $pool = array_values(array_filter($configs, static fn ($c) => $c['kind'] === $kind)) ?: $configs;
            $c = $pool[random_int(0, count($pool) - 1)];
            $cfg = $this->catalog->config((int) $c['id']);
            $model = $this->catalog->model($c['model_code']);
            $km = $kind === 'truck' ? random_int(60, 950) * 1000 + random_int(0, 999) : random_int(40, 700) * 1000;
            $wear = min(0.6, $km / 2000000 + random_int(0, 80) / 1000);
            $this->tx(function () use ($model, $cfg, $km, $wear, $city) {
                $id = $this->create($model, $cfg['part_rows'], 'dealer', null, $city, 'used', $km, $wear, null);
                $nv = (int) $this->db->query('SELECT new_value_cents FROM vehicles WHERE id = ' . $id)->fetchColumn();
                $this->db->prepare('INSERT INTO vehicle_listings (vehicle_id, seller_type, city_code, price_cents) VALUES (?, ?, ?, ?)')
                    ->execute([$id, 'system', $city, self::dealerPrice($nv, $km, $wear)]);
            });
        }
        return $n;
    }

    // ------------------------------------------------------------------ internos

    /** Crea un vehículo con sus piezas montadas. Su valor a nuevo es la suma de las piezas. */
    private function create(array $model, array $parts, string $ownerType, ?int $ownerId, string $city, string $acq, int $km, float $wear, ?int $gameTime): int
    {
        $columns = ['kind' => $model['kind'], 'model' => $model['name'], 'model_code' => $model['code'], 'plate' => $this->plate(), 'owner_type' => $ownerType, 'owner_id' => $ownerId,
            'garage_city' => $city, 'odometer_km' => $km, 'last_service_km' => $km - $km % VehicleState::SERVICE_KM, 'acquisition' => $acq, 'built_game_time_min' => $gameTime];
        // Unas piezas se gastan más que otras, y parte de su desgaste ya no se repara
        $share = ['engine' => 1.0, 'transmission' => 0.8, 'cabin' => 0.6, 'body' => 0.6, 'chassis' => 0.7, 'wheels' => 1.5];
        foreach (VehicleState::parts($model) as $part) {
            $columns['wear_' . $part] = min(1, $wear * $share[$part]);
            if ($part !== 'wheels') {
                $columns['wear_' . $part . '_unfixable'] = $columns['wear_' . $part] * VehicleState::PERMANENT;
            }
        }
        $this->db->prepare('INSERT INTO vehicles (' . implode(', ', array_keys($columns)) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')')
            ->execute(array_values($columns));
        $id = (int) $this->db->lastInsertId();
        $ins = $this->db->prepare('INSERT INTO vehicle_installed_parts (vehicle_id, slot, part_id) VALUES (?, ?, ?)');
        foreach ($parts as $p) {
            $ins->execute([$id, $p['slot'], $p['id']]);
        }
        $this->refreshValue($id);
        return $id;
    }

    /** El valor a nuevo es la suma de las piezas montadas. */
    public function refreshValue(int $vehicleId): void
    {
        $this->db->prepare('UPDATE vehicles SET new_value_cents = (SELECT COALESCE(SUM(p.price_cents), 0) FROM vehicle_installed_parts ip
                            JOIN vehicle_parts p ON p.id = ip.part_id WHERE ip.vehicle_id = ?) WHERE id = ?')->execute([$vehicleId, $vehicleId]);
    }

    /** Vehículo del jugador, bloqueado. $free: que no esté anunciado ni alquilado a otro. */
    public function own(array $player, int $vehicleId, bool $free): array
    {
        $q = $this->db->prepare("SELECT * FROM vehicles WHERE id = ? AND owner_type = 'player' AND owner_id = ? FOR UPDATE");
        $q->execute([$vehicleId, $player['id']]);
        $v = $q->fetch() ?: throw new GameError('err.vehicle_not_yours');
        if ($free) {
            if ($v['renter_player_id'] !== null) {
                throw new GameError('err.vehicle_rented');
            }
            $l = $this->db->prepare("SELECT COUNT(*) FROM vehicle_listings WHERE vehicle_id = ? AND status = 'active'");
            $l->execute([$vehicleId]);
            if ((int) $l->fetchColumn() > 0) {
                throw new GameError('err.vehicle_listed');
            }
        }
        return $v;
    }

    private function checkDlc(array $player, ?string $dlc): void
    {
        if (!(new Players($this->db))->canUseDlc((int) $player['id'], $dlc)) {
            throw new GameError('err.vehicle_dlc');
        }
    }

    private function dealerAccount(): int
    {
        return $this->ledger->account('system', null, 'vehicle_dealer');
    }

    private function transfer(int $vehicleId, string $kind, string $fromType, ?int $fromId, string $toType, ?int $toId, int $price, int $km): void
    {
        $this->db->prepare('INSERT INTO vehicle_transfers (vehicle_id, kind, from_type, from_id, to_type, to_id, price_cents, odometer_km)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([$vehicleId, $kind, $fromType, $fromId, $toType, $toId, $price, $km]);
    }

    /** Concepto contable: modelo y matrícula. */
    public function label(int $vehicleId): string
    {
        $q = $this->db->prepare('SELECT model, plate FROM vehicles WHERE id = ?');
        $q->execute([$vehicleId]);
        $v = $q->fetch();
        return $v ? $v['model'] . ' (' . $v['plate'] . ')' : '#' . $vehicleId;
    }

    /** Matrícula ficticia libre: 4 cifras y 3 consonantes, como las españolas. */
    private function plate(): string
    {
        $l = 'BCDFGHJKLMNPRSTVWXYZ';
        $taken = $this->db->prepare('SELECT 1 FROM vehicles WHERE plate = ?');
        do {
            $plate = sprintf('%04d %s%s%s', random_int(0, 9999), $l[random_int(0, 19)], $l[random_int(0, 19)], $l[random_int(0, 19)]);
            $taken->execute([$plate]);
        } while ($taken->fetchColumn());
        return $plate;
    }

    private function tx(callable $fn): mixed
    {
        $own = !$this->db->inTransaction();
        if ($own) {
            $this->db->beginTransaction();
        }
        try {
            $r = $fn();
            if ($own) {
                $this->db->commit();
            }
            return $r;
        } catch (\Throwable $e) {
            if ($own) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
