<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Garajes: se compran o se alquilan al sistema mientras queden libres en la ciudad, y entre jugadores al precio que quieran.
 * Cada camión que tenga un jugador necesita una plaza. Todos empiezan con una cedida en su residencia, porque ETS2 obliga a tener allí
 * un garaje. Como en el juego, un jugador tiene como mucho uno por ciudad.
 */
final class Garages
{
    /** Plazas de un garaje pequeño y de uno ampliado. */
    public const SMALL = 3;
    public const LARGE = 5;
    /** Plaza cedida en la residencia de quien no tiene allí un garaje. */
    public const LENT = 1;
    /** Ampliarlo cuesta esta parte del precio en su ciudad (la misma que en ETS2). */
    public const UPGRADE_RATE = 0.55;
    /** Parte de lo que vale que paga el sistema al recomprarlo. */
    public const BUYBACK = 0.85;

    private const SELECT = "SELECT g.*, c.name AS city, c.name_en AS city_en, c.slug AS city_slug, c.garage_price_cents, c.dlc,
                COALESCE(u.display_name, co.name) AS owner_name, l.id AS listing_id, l.price_cents AS sale_cents, l.rent_cents, l.description
         FROM garages g JOIN cities c ON c.code = g.city_code
         LEFT JOIN players p ON p.id = g.owner_player_id LEFT JOIN users u ON u.id = p.user_id LEFT JOIN companies co ON co.id = g.owner_company_id
         LEFT JOIN garage_listings l ON l.garage_id = g.id";

    private readonly Rentals $rentals;

    public function __construct(private readonly \PDO $db, private readonly Ledger $ledger)
    {
        $this->rentals = new Rentals($db, $ledger);
    }

    /** Lo que vale un garaje en una ciudad según sus plazas. */
    public static function value(int $cityPriceCents, int $places): int
    {
        return $cityPriceCents + ($places > self::SMALL ? self::upgradePrice($cityPriceCents) : 0);
    }

    public static function upgradePrice(int $cityPriceCents): int
    {
        return (int) round($cityPriceCents * self::UPGRADE_RATE / 100) * 100;
    }

    public static function buyback(int $cityPriceCents, int $places): int
    {
        return (int) floor(self::value($cityPriceCents, $places) * self::BUYBACK);
    }

    // ------------------------------------------------------------------ consultas

    /** Los que el jugador tiene en propiedad o alquilados, con su anuncio y su contrato de alquiler si los hay. */
    public function ofPlayer(int $playerId): array
    {
        $q = $this->db->prepare(self::SELECT . ' WHERE g.owner_player_id = ? OR g.renter_player_id = ? ORDER BY c.name');
        $q->execute([$playerId, $playerId]);
        $rows = $q->fetchAll();
        foreach ($rows as &$g) {
            $g['rental'] = $g['renter_player_id'] === null ? null : $this->rentals->active('garage', (int) $g['id']);
        }
        return $rows;
    }

    /** Anuncios de otros jugadores, en toda Europa o en una ciudad. */
    public function listings(?string $city = null): array
    {
        $q = $this->db->prepare(self::SELECT . ' WHERE l.id IS NOT NULL' . ($city ? ' AND g.city_code = ?' : '') . ' ORDER BY l.id DESC LIMIT 200');
        $q->execute($city ? [$city] : []);
        return $q->fetchAll();
    }

    /** Garajes que puede usar, para escribirlos en la partida. @return array<string, int> código de la ciudad en el juego => plazas */
    public function forGame(int $playerId): array
    {
        $q = $this->db->prepare('SELECT c.game_code, ? FROM players p JOIN cities c ON c.code = p.residence_city WHERE p.id = ?');
        $q->execute([self::LENT, $playerId]);
        $out = $q->fetchAll(\PDO::FETCH_KEY_PAIR);
        $q = $this->db->prepare('SELECT c.game_code, g.places FROM garages g JOIN cities c ON c.code = g.city_code WHERE COALESCE(g.renter_player_id, g.owner_player_id) = ?');
        $q->execute([$playerId]);
        return array_map('intval', array_replace($out, $q->fetchAll(\PDO::FETCH_KEY_PAIR)));
    }

    /** Plazas de camión del jugador y las que ocupa. Un garaje anunciado no cuenta: puede dejar de tenerlo en cualquier momento. */
    public function places(int $playerId): array
    {
        $q = $this->db->prepare(
            'SELECT COALESCE(SUM(IF(l.id IS NULL, g.places, 0)), 0) AS n, COALESCE(MAX(g.city_code = p.residence_city), 0) AS at_home
             FROM players p LEFT JOIN garages g ON COALESCE(g.renter_player_id, g.owner_player_id) = p.id
             LEFT JOIN garage_listings l ON l.garage_id = g.id WHERE p.id = ?'
        );
        $q->execute([$playerId]);
        $r = $q->fetch();
        $q = $this->db->prepare("SELECT COUNT(*) FROM vehicles WHERE kind = 'truck' AND (renter_player_id = ?
                                 OR (owner_type = 'player' AND owner_id = ? AND renter_player_id IS NULL))");
        $q->execute([$playerId, $playerId]);
        return ['total' => (int) $r['n'] + ($r['at_home'] ? 0 : self::LENT), 'used' => (int) $q->fetchColumn()];
    }

    /** Un camión más necesita una plaza libre. Se llama dentro de la transacción de la compra. @throws GameError */
    public function checkRoom(int $playerId): void
    {
        $this->lockPlayer($playerId);
        $p = $this->places($playerId);
        if ($p['used'] >= $p['total']) {
            throw new GameError('err.garage_full');
        }
    }

    // ------------------------------------------------------------------ comprar y alquilar

    /** Compra (o alquila) al sistema uno de los que quedan libres en la ciudad. */
    public function take(array $player, string $cityCode, bool $rent): void
    {
        $this->tx(function () use ($player, $cityCode, $rent) {
            $this->lockPlayer((int) $player['id']);
            $q = $this->db->prepare('SELECT * FROM cities WHERE code = ? FOR UPDATE');
            $q->execute([$cityCode]);
            $city = $q->fetch() ?: throw new GameError('err.city_unknown');
            $this->checkCity($player, $city);
            $q = $this->db->prepare('SELECT COUNT(*) FROM garages WHERE city_code = ?');
            $q->execute([$cityCode]);
            if ((int) $q->fetchColumn() >= (int) $city['garage_slots']) {
                throw new GameError('err.garage_none');
            }
            $price = (int) $city['garage_price_cents'];
            $this->db->prepare('INSERT INTO garages (city_code, owner_player_id, places, price_cents, acquired_at) VALUES (?, ?, ?, ?, NOW())')
                ->execute([$cityCode, $rent ? null : $player['id'], self::SMALL, $price]);
            $id = (int) $this->db->lastInsertId();
            if ($rent) {
                $this->rentals->start($player, 'garage', $id, Rentals::garageRent($price));
            } else {
                $this->pay($player, $price, $this->system(), 'garage_buy', $id, $city['name']);
            }
        });
    }

    /** Compra o alquila el garaje que anuncia otro jugador. */
    public function takeListing(array $player, int $listingId, bool $rent): void
    {
        $this->tx(function () use ($player, $listingId, $rent) {
            $this->lockPlayer((int) $player['id']);
            $q = $this->db->prepare('SELECT garage_id FROM garage_listings WHERE id = ?');
            $q->execute([$listingId]);
            $id = (int) $q->fetchColumn();
            $this->lockGarage($id);
            $q = $this->db->prepare(self::SELECT . ' WHERE l.id = ? FOR UPDATE');
            $q->execute([$listingId]);
            $g = $q->fetch() ?: throw new GameError('err.listing_gone');
            $seller = (int) $g['owner_player_id'];
            if ($seller === (int) $player['id']) {
                throw new GameError('err.listing_own');
            }
            $price = $g[$rent ? 'rent_cents' : 'sale_cents'] ?? throw new GameError('err.listing_gone');
            $this->checkCity($player, ['code' => $g['city_code'], 'dlc' => $g['dlc'], 'has_garage' => 1]);
            $this->db->prepare('DELETE FROM garage_listings WHERE id = ?')->execute([$listingId]);
            if ($rent) {
                $this->rentals->start($player, 'garage', $id, (int) $price);
                return;
            }
            $this->pay($player, (int) $price, $this->ledger->account('player', $seller, 'cash'), 'garage_private', $id, $g['city']);
            $this->db->prepare('UPDATE garages SET owner_player_id = ?, price_cents = ?, acquired_at = NOW() WHERE id = ?')->execute([$player['id'], $price, $id]);
        });
    }

    // ------------------------------------------------------------------ el dueño

    public function upgrade(array $player, int $id): void
    {
        $this->tx(function () use ($player, $id) {
            $g = $this->own($player, $id);
            if ((int) $g['places'] >= self::LARGE) {
                throw new GameError('err.garage_large');
            }
            $this->pay($player, self::upgradePrice((int) $g['garage_price_cents']), $this->system(), 'garage_upgrade', $id, $g['city']);
            $this->db->prepare('UPDATE garages SET places = ? WHERE id = ?')->execute([self::LARGE, $id]);
        });
    }

    /** Se lo vende al sistema: la plaza de la ciudad queda libre para otro. Devuelve lo cobrado. */
    public function sellToSystem(array $player, int $id): int
    {
        return $this->tx(function () use ($player, $id) {
            $g = $this->own($player, $id);
            $this->checkLeaving($player, $g);
            $paid = self::buyback((int) $g['garage_price_cents'], (int) $g['places']);
            $this->pay($player, -$paid, $this->system(), 'garage_buyback', $id, $g['city']);
            // Si es la garantía de un préstamo, se cancela con lo cobrado (y con la caja si no llega)
            $loans = new Loans($this->db, $this->ledger);
            if ($loan = $loans->onGarage($id)) {
                $cash = $this->ledger->account('player', (int) $player['id'], 'cash');
                if ($this->ledger->balanceForUpdate($cash) < $loans->payoff($loan, (int) $player['game_time_min'])['total']) {
                    throw new GameError('err.loan_sale_short');
                }
                $loans->settle($loan, $cash, (int) $player['game_time_min']);
            }
            $this->db->prepare('DELETE FROM garages WHERE id = ?')->execute([$id]);
            return $paid;
        });
    }

    /** Lo anuncia en venta, en alquiler o las dos cosas (0 = no). */
    public function list(array $player, int $id, int $saleCents, int $rentCents, string $description = ''): void
    {
        [$sale, $rent] = VehicleMarket::askingPrices($saleCents, $rentCents);
        $this->tx(function () use ($player, $id, $sale, $rent, $description) {
            $g = $this->own($player, $id);
            $this->checkLeaving($player, $g);
            $loan = (new Loans($this->db, $this->ledger))->onGarage($id);
            if ($loan && ($sale !== null || $loan['held_game_min'] !== null)) {
                throw new GameError($loan['held_game_min'] !== null ? 'err.loan_held' : 'err.loan_lien');
            }
            $this->db->prepare('INSERT INTO garage_listings (garage_id, price_cents, rent_cents, description) VALUES (?, ?, ?, ?)')
                ->execute([$id, $sale, $rent, VehicleMarket::cleanText($description)]);
        });
    }

    public function withdraw(array $player, int $listingId): void
    {
        $q = $this->db->prepare('DELETE l FROM garage_listings l JOIN garages g ON g.id = l.garage_id WHERE l.id = ? AND g.owner_player_id = ?');
        $q->execute([$listingId, $player['id']]);
        if ($q->rowCount() === 0) {
            throw new GameError('err.listing_gone');
        }
    }

    /** El banco embarga un garaje y se lo queda el sistema. Devuelve lo que paga por él; el apunte es de quien llama. */
    public function repossess(int $id): int
    {
        $this->lockGarage($id);
        $q = $this->db->prepare('SELECT g.places, c.garage_price_cents FROM garages g JOIN cities c ON c.code = g.city_code WHERE g.id = ?');
        $q->execute([$id]);
        $g = $q->fetch();
        $this->release($id);
        return self::buyback((int) $g['garage_price_cents'], (int) $g['places']);
    }

    /** Deja de tener dueño. Quien lo tenga alquilado termina el mes que ha pagado. */
    private function release(int $id): void
    {
        $sql = $this->rentals->endWithMonth('garage', $id) ? 'UPDATE garages SET owner_player_id = NULL, owner_company_id = NULL WHERE id = ?' : 'DELETE FROM garages WHERE id = ?';
        $this->db->prepare($sql)->execute([$id]);
    }

    /** Reinicio de la cuenta: los suyos vuelven al sistema. Quien los tenga alquilados termina el mes que ha pagado. */
    public function surrender(int $playerId): void
    {
        $q = $this->db->prepare('SELECT id FROM garages WHERE owner_player_id = ? FOR UPDATE');
        $q->execute([$playerId]);
        foreach ($q->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            $this->release((int) $id);
        }
    }

    // ------------------------------------------------------------------ internos

    private function checkCity(array $player, array $city): void
    {
        if (!$city['has_garage']) {
            throw new GameError('err.garage_not_here');
        }
        if (!(new Players($this->db))->canUseDlc((int) $player['id'], $city['dlc'])) {
            throw new GameError('err.garage_dlc');
        }
        $q = $this->db->prepare('SELECT COUNT(*) FROM garages WHERE city_code = ? AND (owner_player_id = ? OR renter_player_id = ?)');
        $q->execute([$city['code'], $player['id'], $player['id']]);
        if ((int) $q->fetchColumn() > 0) {
            throw new GameError('err.garage_one_per_city');
        }
    }

    /** Garaje suyo, bloqueado, sin alquilar ni anunciar. */
    private function own(array $player, int $id): array
    {
        $this->lockPlayer((int) $player['id']);
        $this->lockGarage($id);
        $q = $this->db->prepare(self::SELECT . ' WHERE g.id = ? AND g.owner_player_id = ?');
        $q->execute([$id, $player['id']]);
        $g = $q->fetch() ?: throw new GameError('err.garage_not_yours');
        if ($g['renter_player_id'] !== null) {
            throw new GameError('err.garage_rented');
        }
        if ($g['listing_id'] !== null) {
            throw new GameError('err.garage_listed');
        }
        return $g;
    }

    /** Sin este garaje, ¿siguen cabiendo sus camiones? En la residencia le queda la plaza cedida. */
    private function checkLeaving(array $player, array $g): void
    {
        $p = $this->places((int) $player['id']);
        $q = $this->db->prepare('SELECT residence_city FROM players WHERE id = ?');
        $q->execute([$player['id']]);
        $lent = $q->fetchColumn() === $g['city_code'] ? self::LENT : 0;
        if ($p['used'] > $p['total'] - (int) $g['places'] + $lent) {
            throw new GameError('err.garage_in_use');
        }
    }

    private function pay(array $player, int $cents, int $to, string $type, int $id, string $city): void
    {
        $cash = $this->ledger->account('player', (int) $player['id'], 'cash');
        if ($this->ledger->balanceForUpdate($cash) < $cents) {
            throw new GameError('err.no_money');
        }
        $this->ledger->post($city, [$cash => -$cents, $to => $cents], $type, $id, (int) $player['game_time_min']);
    }

    private function system(): int
    {
        return $this->ledger->account('system', null, 'real_estate');
    }

    private function lockPlayer(int $id): void
    {
        $this->db->prepare('SELECT id FROM players WHERE id = ? FOR UPDATE')->execute([$id]);
    }

    private function lockGarage(int $id): void
    {
        $this->db->prepare('SELECT id FROM garages WHERE id = ? FOR UPDATE')->execute([$id]);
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
