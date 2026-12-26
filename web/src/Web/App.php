<?php
declare(strict_types=1);

namespace Ets2Economy\Web;

use Ets2Economy\Domain\Accounts;
use Ets2Economy\Domain\Activity;
use Ets2Economy\Domain\Dealerships;
use Ets2Economy\Domain\Dlcs;
use Ets2Economy\Domain\GameError;
use Ets2Economy\Domain\GameLink;
use Ets2Economy\Domain\Garages;
use Ets2Economy\Domain\Geo;
use Ets2Economy\Domain\Insurance;
use Ets2Economy\Domain\JobBoard;
use Ets2Economy\Domain\Ledger;
use Ets2Economy\Domain\Licenses;
use Ets2Economy\Domain\LiveMap;
use Ets2Economy\Domain\Lenders;
use Ets2Economy\Domain\Loans;
use Ets2Economy\Domain\MapProjection;
use Ets2Economy\Domain\Players;
use Ets2Economy\Domain\Rentals;
use Ets2Economy\Domain\Restart;
use Ets2Economy\Domain\Store;
use Ets2Economy\Domain\Travel;
use Ets2Economy\Domain\Trips;
use Ets2Economy\Domain\VehicleCatalog;
use Ets2Economy\Domain\VehicleMarket;
use Ets2Economy\Domain\VehicleState;
use Ets2Economy\Domain\Workshop;
use Ets2Economy\Security\Auth;
use Ets2Economy\Security\Headers;
use Ets2Economy\Security\QrCode;
use Ets2Economy\Security\Totp;

/**
 * Web pública (indexable, renderizada en servidor) y panel privado del jugador (noindex).
 * Cada método de página devuelve el HTML; las acciones POST redirigen (patrón POST/redirect/GET).
 */
final class App
{
    private I18n $i18n;
    private string $route = 'home';
    private array $params = [];
    private ?array $player = null;
    private ?Ledger $ledger = null;

    /** Garajes ocupados (g.n) y empresas presentes, con sede o garaje (e.n), por ciudad. */
    private const GARAGE_JOINS = 'LEFT JOIN (SELECT city_code, COUNT(*) AS n FROM garages GROUP BY city_code) g ON g.city_code = c.code
             LEFT JOIN (SELECT city, COUNT(DISTINCT company) AS n FROM (SELECT city_code AS city, owner_company_id AS company FROM garages WHERE owner_company_id IS NOT NULL
                        UNION SELECT hq_city, id FROM companies) x GROUP BY city) e ON e.city = c.code';

    public function __construct(private readonly \Closure $dbFactory, private readonly array $cfg)
    {
    }

    private ?\PDO $pdo = null;

    private function db(): \PDO
    {
        return $this->pdo ??= ($this->dbFactory)();
    }

    private function ledger(): Ledger
    {
        return $this->ledger ??= new Ledger($this->db());
    }

    private ?Auth $auth = null;

    private function auth(): Auth
    {
        return $this->auth ??= Auth::fromGlobals($this->db(), $this->cfg);
    }

    /** Páginas de la cuenta fuera del panel: noindex, sin caché y, si ya has entrado, te mandan al panel. */
    private const ACCOUNT_ROUTES = ['login', 'register', 'password.forgot', 'password.reset'];

    public function handle(string $method, string $path, array $server): void
    {
        $https = ($server['HTTPS'] ?? '') === 'on' || ($server['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        Headers::send($https);
        if ($path === '/' || $path === '') {
            $lang = I18n::negotiate($server['HTTP_ACCEPT_LANGUAGE'] ?? '');
            header('Vary: Accept-Language');
            $this->redirect('/' . $lang . '/', 302);
            return;
        }
        if ($path === '/sitemap.xml') {
            $this->sitemap();
            return;
        }
        $segments = explode('/', ltrim($path, '/'), 2);
        $lang = in_array($segments[0], Routes::LANGS, true) ? $segments[0] : null;
        $this->i18n = new I18n($lang ?? I18n::negotiate($server['HTTP_ACCEPT_LANGUAGE'] ?? ''));
        if ($lang === null) {
            $this->notFound();
            return;
        }
        if ($path === '/' . $lang) {
            $this->redirect('/' . $lang . '/', 301);
            return;
        }
        $m = Routes::match($lang, $segments[1] ?? '');
        if ($m === null && ($moved = Routes::MOVED[$lang][trim($segments[1] ?? '', '/')] ?? null)) {
            $this->redirect(Routes::path($moved, $lang), 301);
            return;
        }
        if ($m === null) {
            $this->notFound();
            return;
        }
        [$this->route, $this->params] = $m;

        Session::start($https);
        if ($uid = Session::userId()) {
            // si la contraseña cambió o se cerraron todas las sesiones desde otro sitio, esta deja de valer
            if ($this->auth()->sessionEpoch($uid) !== Session::epoch()) {
                Session::logout();
                Session::flash('info', 'flash.session_closed');
            } else {
                $this->player = (new Players($this->db()))->byUser($uid);
                if (!$this->player) {
                    Session::logout();
                } else {
                    $rentals = $this->rentals();
                    if ($rentals->settle((int) $this->player['id'])) {
                        $this->player = (new Players($this->db()))->byUser($uid); // ha cambiado su dinero
                        if ($rentals->events['withdrawn']) {
                            Session::flash('error', 'flash.lease_withdrawn');
                        } elseif ($rentals->events['missed']) {
                            Session::flash('error', 'flash.lease_missed');
                        }
                    }
                    $this->collectLoans();
                }
            }
        }

        if ($this->player && str_starts_with($this->route, 'panel') && $method === 'GET') {
            // Renovaciones y plazos vencidos antes de enseñar el saldo
            $this->insurance()->tick((int) $this->player['id']);
        }

        try {
            if ($method === 'POST') {
                if (!Session::checkCsrf($_POST['_csrf'] ?? null)) {
                    Session::flash('error', 'err.csrf');
                    $this->redirect($path);
                    return;
                }
                $this->post();
                return;
            }
            $this->page();
        } catch (NotFound) {
            $this->notFound();
        }
    }

    /** Cobra las cuotas que hayan vencido y avisa si alguna no se ha podido pagar. */
    private function collectLoans(): void
    {
        $r = $this->loans()->collect((int) $this->player['id']);
        if (array_sum($r) === 0) {
            return;
        }
        $this->player = (new Players($this->db()))->byUser((int) $this->player['user_id']);
        if ($r['seized']) {
            Session::flash('error', 'flash.loan_seized');
        } elseif ($r['missed']) {
            Session::flash('error', 'flash.loan_missed');
        }
    }

    private function loans(): Loans
    {
        return new Loans($this->db(), $this->ledger());
    }

    // ------------------------------------------------------------------ GET

    private function page(): void
    {
        $private = str_starts_with($this->route, 'panel');
        if ($private && !$this->player) {
            Session::flash('info', 'flash.login_needed');
            $this->redirect($this->url('login'));
            return;
        }
        if (in_array($this->route, self::ACCOUNT_ROUTES, true) && $this->player) {
            $this->redirect($this->url('panel'));
            return;
        }
        $method = 'page' . str_replace('.', '', ucwords($this->route, '.'));
        $view = $this->view();
        $html = $this->$method($view);
        header('Content-Type: text/html; charset=utf-8');
        if ($private || in_array($this->route, [...self::ACCOUNT_ROUTES, 'email.verify'], true)) {
            Headers::private();
        }
        echo $html;
    }

    private function pageHome(View $v): string
    {
        $stats = $this->db()->query(
            "SELECT (SELECT COUNT(*) FROM players) AS players, (SELECT COUNT(*) FROM companies) AS companies,
                    (SELECT COUNT(*) FROM cities) AS cities, (SELECT SUM(garage_slots) FROM cities) - (SELECT COUNT(*) FROM garages) AS free_garages,
                    (SELECT COUNT(*) FROM jobs WHERE status = 'delivered') AS deliveries"
        )->fetch();
        return $v->render('home', ['stats' => $stats, 'feed' => (new Activity($this->db()))->recentDeliveries(6)]);
    }

    private function pageMap(View $v): string
    {
        $activity = new Activity($this->db());
        $drivers = $activity->driversByCity();
        $cities = [];
        foreach ($this->db()->query(
            'SELECT c.code, c.slug, c.name, c.name_en, c.lat, c.lon, c.dlc, c.garage_slots,
                    COALESCE(g.n, 0) AS garages, COALESCE(e.n, 0) AS companies
             FROM cities c ' . self::GARAGE_JOINS . ' WHERE c.lat IS NOT NULL'
        )->fetchAll() as $c) {
            [$c['x'], $c['y']] = MapProjection::point((float) $c['lat'], (float) $c['lon']);
            $c['drivers'] = (int) ($drivers[$c['code']] ?? 0);
            $cities[] = $c;
        }
        $jobs = [];
        $live = (new LiveMap($this->db()))->onlinePlayers();
        foreach ($activity->activeJobs() as $j) {
            if (in_array((int) $j['player_id'], $live, true)) {
                continue; // su camión ya sale donde está de verdad
            }
            [$j['x1'], $j['y1']] = MapProjection::point((float) $j['from_lat'], (float) $j['from_lon']);
            [$j['x2'], $j['y2']] = MapProjection::point((float) $j['to_lat'], (float) $j['to_lon']);
            $jobs[] = $j;
        }
        return $v->render('map', ['cities' => $cities, 'jobs' => $jobs, 'driversTotal' => array_sum($drivers)]);
    }

    private function pageGuide(View $v): string
    {
        return $v->render('guide', [
            'licenses' => (new Licenses($this->db(), $this->ledger()))->catalog(),
            'dlcs' => $this->db()->query('SELECT d.*, (SELECT COUNT(*) FROM cities c WHERE c.dlc = d.code) AS cities FROM dlcs d ORDER BY name')->fetchAll(),
            'cargos' => $this->db()->query("SELECT required_license, COUNT(*) AS n, MIN(rate_cents_km) AS rate_min, MAX(rate_cents_km) AS rate_max,
                                             SUBSTRING_INDEX(GROUP_CONCAT(name ORDER BY CRC32(code) SEPARATOR ', '), ', ', 5) AS name,
                                             SUBSTRING_INDEX(GROUP_CONCAT(name_en ORDER BY CRC32(code) SEPARATOR ', '), ', ', 5) AS name_en
                                             FROM cargo_types WHERE active = 1 GROUP BY required_license ORDER BY MIN(rate_cents_km)")->fetchAll(),
        ]);
    }

    private function pageManual(View $v): string
    {
        return $v->render('manual');
    }

    private function pageCities(View $v): string
    {
        $rows = $this->db()->query(
            "SELECT c.*, co.name AS country, co.name_en AS country_en, co.code AS country_code, d.name AS dlc_name,
                    c.garage_slots, c.garage_price_cents, COALESCE(g.n, 0) AS garages, COALESCE(e.n, 0) AS companies
             FROM cities c JOIN countries co ON co.code = c.country_code LEFT JOIN dlcs d ON d.code = c.dlc
             " . self::GARAGE_JOINS
        )->fetchAll();
        $byCountry = [];
        foreach ($rows as $r) {
            $byCountry[$v->name($r, 'country')][] = $r;
        }
        $coll = $this->collator();
        uksort($byCountry, [$coll, 'compare']);
        foreach ($byCountry as &$list) {
            usort($list, fn ($a, $b) => $coll->compare($v->name($a), $v->name($b)));
        }
        return $v->render('cities', ['byCountry' => $byCountry, 'total' => count($rows)]);
    }

    private function pageCity(View $v): string
    {
        $q = $this->db()->prepare(
            "SELECT c.*, co.name AS country, co.name_en AS country_en, d.name AS dlc_name,
                    COALESCE(g.n, 0) AS garages, COALESCE(e.n, 0) AS companies_n
             FROM cities c JOIN countries co ON co.code = c.country_code LEFT JOIN dlcs d ON d.code = c.dlc
             " . self::GARAGE_JOINS . " WHERE c.slug = ?"
        );
        $q->execute([$this->params['slug']]);
        $city = $q->fetch() ?: throw new NotFound();
        $near = [];
        foreach ($this->db()->query('SELECT code, slug, name, name_en, lat, lon FROM cities WHERE lat IS NOT NULL')->fetchAll() as $c) {
            if ($c['code'] !== $city['code']) {
                $c['km'] = Geo::between($city, $c);
                $near[] = $c;
            }
        }
        usort($near, static fn ($a, $b) => $a['km'] <=> $b['km']);
        $companies = $this->db()->prepare(
            'SELECT co.name, co.slug, co.hq_city = ? AS hq, g.id IS NOT NULL AS garage FROM companies co
             LEFT JOIN garages g ON g.owner_company_id = co.id AND g.city_code = ?
             WHERE co.hq_city = ? OR g.id IS NOT NULL ORDER BY co.name'
        );
        $companies->execute([$city['code'], $city['code'], $city['code']]);
        $residents = $this->db()->prepare('SELECT COUNT(*) FROM players WHERE residence_city = ?');
        $residents->execute([$city['code']]);
        return $v->render('city', [
            'city' => $city,
            'near' => array_slice($near, 0, 8),
            'companies' => $companies->fetchAll(),
            'residents' => (int) $residents->fetchColumn(),
            'listings' => $this->listings($city['code']),
            'shops' => $this->shops()->inCity($city['code']),
            'garageListings' => $this->garages()->listings($city['code']),
        ]);
    }

    private function pageCompanies(View $v): string
    {
        $rows = $this->db()->query(
            "SELECT co.*, c.name AS city, c.name_en AS city_en, c.slug AS city_slug,
                    (SELECT COUNT(*) FROM garages g WHERE g.owner_company_id = co.id) AS garages,
                    (SELECT COUNT(*) FROM vehicles ve WHERE ve.owner_type = 'company' AND ve.owner_id = co.id) AS vehicles
             FROM companies co JOIN cities c ON c.code = co.hq_city ORDER BY garages DESC, vehicles DESC, co.created_at"
        )->fetchAll();
        return $v->render('companies', ['companies' => $rows]);
    }

    private function pageCompany(View $v): string
    {
        $q = $this->db()->prepare(
            'SELECT co.*, c.name AS city, c.name_en AS city_en, c.slug AS city_slug, u.display_name AS owner
             FROM companies co JOIN cities c ON c.code = co.hq_city JOIN players p ON p.id = co.owner_player_id
             JOIN users u ON u.id = p.user_id WHERE co.slug = ?'
        );
        $q->execute([$this->params['slug']]);
        $company = $q->fetch() ?: throw new NotFound();
        $g = $this->db()->prepare('SELECT c.name, c.name_en, c.slug, g.places FROM garages g JOIN cities c ON c.code = g.city_code WHERE g.owner_company_id = ?');
        $g->execute([$company['id']]);
        return $v->render('company', ['company' => $company, 'garages' => $g->fetchAll()]);
    }

    private function shops(): Dealerships
    {
        return new Dealerships($this->db());
    }

    /** Tiendas de la más cercana al jugador a la más lejana, con 'km'; sin entrar, tal cual. */
    private function byDistance(array $shops): array
    {
        return $this->player ? Dealerships::sorted($shops, Dealerships::where($this->player)) : $shops;
    }

    /** 'truck', 'trailer' o null (todo), según ?kind= */
    private static function kind(): ?string
    {
        return in_array($_GET['kind'] ?? '', ['truck', 'trailer'], true) ? $_GET['kind'] : null;
    }

    private function cash(): ?int
    {
        return $this->player ? (int) $this->player['cash_cents'] : null;
    }

    /** Mercado: marcas con concesionario oficial. */
    private function pageMarket(View $v): string
    {
        $kind = self::kind() ?? 'truck';
        $dealers = [];
        foreach ($this->byDistance($this->shops()->official()) as $d) {
            $dealers[$d['brand']][] = $d;
        }
        $brands = [];
        foreach ((new VehicleCatalog($this->db()))->models($kind) as $m) {
            if ($m['sold_new'] && isset($dealers[$m['brand']])) {
                $brands[$m['brand']][] = $m;
            }
        }
        return $v->render('market', ['kind' => $kind, 'brands' => $brands, 'dealers' => $dealers]);
    }

    private function pageMarketBrand(View $v): string
    {
        $dealers = $this->shops()->ofBrand($this->params['slug']) ?: throw new NotFound();
        return $v->render('market_brand', [
            'brand' => $dealers[0]['brand'],
            'dealers' => $this->byDistance($dealers),
            'models' => $this->modelsOf($dealers[0]['brand']),
        ]);
    }

    /** Un concesionario: los modelos de su marca y, del elegido con ?model=, las configuraciones con sus precios. */
    private function pageMarketDealer(View $v): string
    {
        $shop = $this->shops()->find($this->params['slug']);
        if (!$shop || $shop['kind'] !== 'official') {
            throw new NotFound();
        }
        $models = array_column($this->modelsOf($shop['brand']), null, 'slug');
        $slug = is_string($_GET['model'] ?? null) && isset($models[$_GET['model']]) ? $_GET['model'] : array_key_first($models);
        return $v->render('market_dealer', [
            'shop' => $shop, 'models' => $models, 'model' => $models[$slug],
            'configs' => (new VehicleCatalog($this->db()))->configs($models[$slug]['code']),
            // La grúa trae los nuevos desde el concesionario de la marca que esté más cerca, sea este u otro
            'nearest' => $this->player ? $this->shops()->nearestOfficial($shop['brand'], $this->player['current_city']) : null,
            'cash' => $this->cash(),
        ]);
    }

    /** @return list<array> modelos que una marca vende nuevos */
    private function modelsOf(string $brand): array
    {
        return array_values(array_filter((new VehicleCatalog($this->db()))->models(),
            static fn (array $m): bool => $m['brand'] === $brand && $m['sold_new'] && $m['kind'] !== 'bus'));
    }

    private function pageMarketUsed(View $v): string
    {
        return $v->render('market_used', ['shops' => $this->byDistance($this->shops()->used())]);
    }

    private function pageMarketShop(View $v): string
    {
        $shop = $this->shops()->find($this->params['slug']);
        if (!$shop || $shop['kind'] !== 'used') {
            throw new NotFound();
        }
        $market = $this->market();
        $market->restock($shop['city_code']);
        $all = $market->listings('system', null, $shop['city_code']);
        $kind = self::kind();
        return $v->render('market_shop', [
            'shop' => $shop, 'kind' => $kind, 'count' => array_count_values(array_column($all, 'kind')),
            'listings' => array_filter($all, static fn (array $l): bool => $kind === null || $l['kind'] === $kind),
            'cash' => $this->cash(),
        ]);
    }

    private function pageMarketPlayers(View $v): string
    {
        return $v->render('market_players', ['kind' => self::kind(), 'listings' => $this->market()->listings('private', self::kind()), 'cash' => $this->cash()]);
    }

    private function pageMarketGarages(View $v): string
    {
        return $v->render('market_garages', ['listings' => $this->garages()->listings(), 'cash' => $this->cash()]);
    }

    /** Un anuncio con todo lo que se sabe del vehículo: lo acompaña aunque cambie de dueño. */
    private function pageListing(View $v): string
    {
        $market = $this->market();
        $slug = $this->params['slug'];
        $l = (ctype_digit($slug) && strlen($slug) < 19 ? $market->listings(id: (int) $slug)[0] ?? null : null) ?? throw new NotFound();
        $id = (int) $l['vehicle_id'];
        return $v->render('listing', [
            'cash' => $this->cash(),
            'l' => $l, 'veh' => $market->vehicle($id), 'installed' => $market->installed($id),
            'history' => $market->transfers($id), 'log' => (new VehicleState($this->db()))->history($id),
        ]);
    }

    private function pageLenders(View $v): string
    {
        return $v->render('lenders', ['cities' => $this->lenderCities()]);
    }

    private function pageLender(View $v): string
    {
        if (!isset(Lenders::ALL[$this->params['slug']])) {
            throw new NotFound();
        }
        return $v->render('lender', ['code' => $this->params['slug'], 'cities' => $this->lenderCities()]);
    }

    /** @return array<string, array> sedes de las financieras, por código de ciudad */
    private function lenderCities(): array
    {
        $codes = array_column(Lenders::ALL, 'city');
        $q = $this->db()->prepare('SELECT code, slug, name, name_en FROM cities WHERE code IN (' . implode(', ', array_fill(0, count($codes), '?')) . ')');
        $q->execute($codes);
        return array_column($q->fetchAll(), null, 'code');
    }

    private function pageVehicles(View $v): string
    {
        $cat = new VehicleCatalog($this->db());
        $byKind = [];
        foreach ($cat->models() as $m) {
            $byKind[$m['kind']][$m['brand']][] = $m;
        }
        return $v->render('vehicles', ['byKind' => $byKind, 'totals' => $cat->totals()]);
    }

    private function pageVehicle(View $v): string
    {
        $cat = new VehicleCatalog($this->db());
        $model = $cat->model($this->params['slug']) ?? throw new NotFound();
        return $v->render('vehicle', [
            'model' => $model,
            'configs' => $cat->configs($model['code']),
            'dealers' => $model['sold_new'] ? array_slice($this->byDistance(array_filter($this->shops()->official(),
                static fn (array $d): bool => $d['brand'] === $model['brand'])), 0, 3) : [],
            'parts' => $cat->partsBySlot($model['code']),
            'used' => array_values(array_filter($this->market()->listings(null, $model['kind']), static fn ($l) => $l['model_code'] === $model['code'])),
            'cash' => $this->player ? $this->ledger()->balance($this->ledger()->account('player', (int) $this->player['id'], 'cash')) : null,
        ]);
    }

    private function listings(?string $city = null): array
    {
        return $this->market()->listings(null, null, $city);
    }

    private function rentals(): Rentals
    {
        return new Rentals($this->db(), $this->ledger());
    }

    private function garages(): Garages
    {
        return new Garages($this->db(), $this->ledger());
    }

    private function market(): VehicleMarket
    {
        return new VehicleMarket($this->db(), $this->ledger());
    }

    private function pageRegister(View $v): string
    {
        return $v->render('register', ['cities' => $this->citySelect(true)]);
    }

    private function pageLogin(View $v): string
    {
        // contraseña ya comprobada: falta el código de la app o uno de recuperación
        return Session::pending2fa() ? $v->render('login_2fa') : $v->render('login');
    }

    private function pagePasswordForgot(View $v): string
    {
        return $v->render('password_forgot');
    }

    private function pagePasswordReset(View $v): string
    {
        return $v->render('password_reset', ['valid' => $this->auth()->peekToken('reset', $this->params['slug']) !== null]);
    }

    /** Enlace del correo de verificación. Marca el correo como confirmado y lleva al panel o a entrar. */
    private function pageEmailVerify(View $v): string
    {
        $uid = $this->auth()->verifyEmail($this->params['slug']);
        Session::flash($uid ? 'ok' : 'error', $uid ? 'flash.email_verified' : 'err.token');
        $this->redirect($this->url($this->player ? 'panel.security' : 'login'));
        return '';
    }

    private function pagePanelSecurity(View $v): string
    {
        $user = $this->auth()->user((int) $this->player['user_id']);
        $setup = null;
        if (!Auth::hasTotp($user) && isset($_SESSION['totp_setup'])) {
            $secret = $_SESSION['totp_setup'];
            $uri = Totp::uri($secret, $user['email'], Auth::ISSUER);
            $setup = ['secret' => Totp::pretty($secret), 'qr' => QrCode::encode($uri)->svg(220, $this->i18n->t('security.qr_alt'))];
        }
        $codes = $_SESSION['recovery_codes'] ?? null;
        unset($_SESSION['recovery_codes']);
        return $v->render('panel/security', [
            'user' => $user,
            'totp' => Auth::hasTotp($user),
            'setup' => $setup,
            'codes' => $codes,
            'codesLeft' => $this->auth()->recoveryCodesLeft((int) $user['id']),
            'events' => $this->auth()->recentEvents((int) $user['id']),
        ]);
    }

    private function pageLogout(View $v): string
    {
        // GET /salir muestra un botón (cerrar sesión es POST para que no lo dispare un enlace)
        return $v->render('logout');
    }

    private function pagePanel(View $v): string
    {
        $p = $this->player;
        $cash = $this->ledger()->account('player', (int) $p['id'], 'cash');
        $players = new Players($this->db());
        return $v->render('panel/home', [
            'cash' => $this->ledger()->balance($cash),
            'statement' => $this->ledger()->statement($cash, 5),
            'licenses' => (new Licenses($this->db(), $this->ledger()))->catalog($p),
            'job' => (new JobBoard($this->db(), $this->ledger()))->active((int) $p['id']),
            'city' => $this->city($p['current_city']),
            'home' => $this->city($p['residence_city']),
            'dlcs' => $players->dlcs((int) $p['id']),
            'feed' => (new Activity($this->db()))->recentDeliveries(5, (int) $p['id']),
            'loans' => array_filter($this->loans()->all((int) $p['id']), static fn ($l) => $l['status'] !== 'paid'),
            'uninsured' => $this->insurance()->uninsuredTrucks((int) $p['id']),
            'openClaims' => count(array_filter($this->insurance()->claims((int) $p['id']), static fn (array $c) => $c['status'] === 'open')),
        ]);
    }

    private function pagePanelJobs(View $v): string
    {
        $p = $this->player;
        $board = new JobBoard($this->db(), $this->ledger());
        $players = new Players($this->db());
        $owned = $players->licenses((int) $p['id']);
        $offers = $board->offersIn($p['current_city']);
        foreach ($offers as &$o) {
            $o['locked'] = !in_array($o['required_license'], $owned, true) ? 'license'
                : (!$players->canUseDlc((int) $p['id'], $o['to_dlc']) ? 'dlc' : null);
        }
        unset($o);
        $job = $board->active((int) $p['id']);
        return $v->render('panel/jobs', [
            'offers' => $offers,
            'own' => JobBoard::ownTruck($p),
            'job' => $job,
            'city' => $this->city($p['current_city']),
        ]);
    }

    /** Historial de viajes hechos en ETS2: totales de la carrera y lista por páginas. */
    private function pagePanelTrips(View $v): string
    {
        $id = (int) $this->player['id'];
        $trips = new Trips($this->db());
        $show = $_GET['show'] ?? null;
        $filter = in_array($show, ['incidents', 'cancelled'], true) ? $show : null;
        $page = max(1, min(10000, (int) (is_string($_GET['page'] ?? null) ? $_GET['page'] : 1)));
        $history = $trips->history($id, $filter, $page);
        return $v->render('panel/trips', $history + [
            'filter' => $filter, 'page' => $page, 'pages' => (int) ceil($history['total'] / Trips::PAGE),
            'career' => $trips->career($id), 'series' => $trips->progress($id),
        ]);
    }

    /** Ficha de un viaje: datos, recorrido y registro. Solo la ve su conductor. */
    private function pagePanelTrip(View $v): string
    {
        $trips = new Trips($this->db());
        $slug = $this->params['slug'];
        $trip = (ctype_digit($slug) && strlen($slug) < 19 ? $trips->find((int) $this->player['id'], (int) $slug) : null) ?? throw new NotFound();
        $cities = [];
        foreach ($this->db()->query('SELECT code, name, name_en, lat, lon FROM cities WHERE lat IS NOT NULL')->fetchAll() as $c) {
            [$c['x'], $c['y']] = MapProjection::point((float) $c['lat'], (float) $c['lon']);
            $cities[] = $c;
        }
        return $v->render('panel/trip', ['trip' => $trip, 'log' => $trips->log((int) $trip['id']), 'track' => $trips->track((int) $trip['id']), 'cities' => $cities]);
    }

    private function pagePanelTravel(View $v): string
    {
        $p = $this->player;
        $from = $this->city($p['current_city']);
        $players = new Players($this->db());
        $dest = [];
        foreach ($this->citySelect() as $country => $cities) {
            foreach ($cities as $c) {
                if ($c['code'] !== $from['code'] && $players->canUseDlc((int) $p['id'], $c['dlc'])) {
                    $c['km'] = Geo::between($from, $c);
                    $dest[$country][] = $c;
                }
            }
        }
        $trips = $this->db()->prepare(
            'SELECT t.*, f.name AS from_name, f.name_en AS from_name_en, d.name AS to_name, d.name_en AS to_name_en
             FROM player_trips t JOIN cities f ON f.code = t.from_city JOIN cities d ON d.code = t.to_city
             WHERE t.player_id = ? ORDER BY t.id DESC LIMIT 10'
        );
        $trips->execute([$p['id']]);
        $homeKm = $p['residence_city'] === $from['code'] ? 0 : Geo::between($from, $this->city($p['residence_city']));
        return $v->render('panel/travel', [
            'from' => $from,
            'home' => $this->city($p['residence_city']),
            'homeKm' => $homeKm,
            'dest' => $dest,
            'trips' => $trips->fetchAll(),
            'cash' => $this->ledger()->balance($this->ledger()->account('player', (int) $p['id'], 'cash')),
            'selected' => (string) ($_GET['to'] ?? ''),
            'truck' => (new VehicleState($this->db()))->active((int) $p['id'], 'truck'),
            'emptyTo' => $p['empty_trip_to'] !== null ? $this->city($p['empty_trip_to']) : null,
        ]);
    }

    /** Banco: préstamos del jugador y, con ?config= o ?listing=, el estudio de una compra. */
    private function pagePanelBank(View $v): string
    {
        $id = (int) $this->player['id'];
        $loans = $this->loans();
        $history = $loans->history($this->player);
        $offer = null;
        $type = isset($_GET['config']) ? 'config' : (isset($_GET['listing']) ? 'listing' : null);
        if ($type !== null) {
            $get = static fn (string $k): string => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
            try {
                $asset = $loans->asset($type, (int) $get($type));
            } catch (GameError) {
                throw new NotFound();
            }
            $down = $get('down') !== '' ? self::cents($get('down')) : Loans::minDown($asset);
            $studies = [];
            foreach (Loans::terms($asset['used']) as $months) {
                $studies[$months] = Loans::study($asset, $history, $down, $months);
            }
            // Si no se elige plazo, el más corto que se aprueba; si no hay ninguno, el más largo
            $approved = array_keys(array_filter($studies, static fn ($s) => !$s['reasons']));
            $term = (int) $get('term');
            $offer = ['asset' => $asset, 'studies' => $studies, 'study' => $studies[$term] ?? $studies[$approved[0] ?? array_key_last($studies)]];
        }
        return $v->render('panel/bank', ['tow' => ($_GET['delivery'] ?? '') === 'tow', 'loans' => $loans->all($id), 'history' => $history, 'offer' => $offer]);
    }

    private function pagePanelLoan(View $v): string
    {
        $loans = $this->loans();
        $slug = $this->params['slug'];
        $loan = (ctype_digit($slug) && strlen($slug) < 19 ? $loans->find((int) $this->player['id'], (int) $slug) : null) ?? throw new NotFound();
        return $v->render('panel/loan', [
            'loan' => $loan, 'rows' => $loans->installments((int) $loan['id']),
            'payoff' => $loan['status'] === 'paid' ? null : $loans->payoff($loan, (int) $this->player['game_time_min']),
        ]);
    }

    private function pagePanelFleet(View $v): string
    {
        return $v->render('panel/fleet', [
            'loans' => array_column(array_filter($this->loans()->all((int) $this->player['id']), static fn ($l) => $l['status'] === 'active'), null, 'vehicle_id'),
            'fleet' => $this->market()->fleet((int) $this->player['id']),
            'driving' => array_column(array_filter((new VehicleState($this->db()))->forGame((int) $this->player['id'])), 'id'),
            'cash' => $this->ledger()->balance($this->ledger()->account('player', (int) $this->player['id'], 'cash')),
        ]);
    }

    /** Contratos con financieras y, con ?config= o ?listing=, lo que ofrece cada una por ese vehículo. */
    private function pagePanelLeasing(View $v): string
    {
        $lenders = new Lenders($this->db(), $this->ledger());
        $type = isset($_GET['config']) ? 'config' : (isset($_GET['listing']) ? 'listing' : null);
        $asset = $facts = null;
        $offers = [];
        if ($type !== null) {
            try {
                $asset = $lenders->asset($type, is_string($_GET[$type]) ? (int) $_GET[$type] : 0);
            } catch (GameError) {
                throw new NotFound();
            }
            $facts = $lenders->facts($this->player);
            foreach (array_keys(Lenders::ALL) as $code) {
                $offers[$code] = Lenders::offer($code, $asset['price']) + ['reasons' => Lenders::reasons($code, $asset, $facts)];
            }
            // Primero las que lo aceptan, de la más barata a la más cara
            uasort($offers, static fn ($a, $b) => [$a['reasons'] !== [], $a['rent']] <=> [$b['reasons'] !== [], $b['rent']]);
        }
        return $v->render('panel/leasing', ['tow' => ($_GET['delivery'] ?? '') === 'tow', 'asset' => $asset, 'facts' => $facts, 'offers' => $offers, 'leases' => $this->rentals()->leases((int) $this->player['id'])]);
    }

    private function pagePanelGarages(View $v): string
    {
        $id = (int) $this->player['id'];
        $players = new Players($this->db());
        $garages = $this->garages()->ofPlayer($id);
        $taken = array_column($garages, 'city_code');
        $cities = [];
        foreach ($this->citySelect(true) as $country => $list) {
            if ($list = array_filter($list, static fn ($c) => !in_array($c['code'], $taken, true) && $players->canUseDlc($id, $c['dlc']))) {
                $cities[$country] = $list;
            }
        }
        return $v->render('panel/garages', [
            'garages' => $garages,
            'places' => $this->garages()->places($id),
            'listings' => array_filter($this->garages()->listings(), static fn ($l) => (int) $l['owner_player_id'] !== $id),
            'cities' => $cities,
            'home' => $this->city($this->player['residence_city']),
            'cash' => $this->ledger()->balance($this->ledger()->account('player', $id, 'cash')),
        ]);
    }

    private function pagePanelVehicle(View $v): string
    {
        $market = $this->market();
        $veh = $market->vehicle((int) $this->params['slug']);
        $me = (int) $this->player['id'];
        $own = $veh && $veh['owner_type'] === 'player' && (int) $veh['owner_id'] === $me;
        if (!$own && (!$veh || (int) $veh['renter_player_id'] !== $me)) {
            throw new NotFound();
        }
        $listed = $this->db()->prepare("SELECT COUNT(*) FROM vehicle_listings WHERE vehicle_id = ? AND status = 'active'");
        $listed->execute([$veh['id']]);
        return $v->render('panel/vehicle', [
            'veh' => $veh,
            'installed' => $market->installed((int) $veh['id']),
            'listed' => (int) $listed->fetchColumn() > 0,
            'offer' => VehicleMarket::dealerOffer((int) $veh['new_value_cents'], (int) $veh['odometer_km'], VehicleMarket::wear($veh)),
            'history' => $market->transfers((int) $veh['id']),
            'own' => $own,
            'rental' => $this->rentals()->active('vehicle', (int) $veh['id']),
            'loan' => ($loan = $this->loans()->onVehicle((int) $veh['id'])) ? $this->loans()->find((int) $this->player['id'], (int) $loan['id']) : null,
            'log' => (new VehicleState($this->db()))->history((int) $veh['id']),
            'cash' => $this->ledger()->balance($this->ledger()->account('player', (int) $this->player['id'], 'cash')),
        ]);
    }

    private function pagePanelStore(View $v): string
    {
        $id = (int) $this->player['id'];
        // Solo los suyos: a uno alquilado no se le cambian piezas
        $own = array_filter($this->market()->fleet($id), static fn (array $r) => $r['owner_type'] === 'player' && (int) $r['owner_id'] === $id);
        return $v->render('panel/store', ['fleet' => $own]);
    }

    private function pagePanelStoreVehicle(View $v): string
    {
        $id = (int) $this->player['id'];
        $veh = $this->market()->vehicle((int) $this->params['slug']);
        if (!$veh || $veh['owner_type'] !== 'player' || (int) $veh['owner_id'] !== $id || !$veh['model_code']) {
            throw new NotFound();
        }
        $store = new Store($this->db(), $this->ledger());
        $garage = $store->garage($id, $veh);
        $slot = is_string($_GET['slot'] ?? null) && isset($garage['options'][$_GET['slot']]) ? $_GET['slot'] : null;
        $quote = $quoteError = null;
        if (isset($_GET['part'])) {
            try {
                $quote = $store->quote($id, $veh, (int) $_GET['part'], $garage);
                $slot = $quote['part']['slot'];
            } catch (GameError $e) {
                $quoteError = $this->i18n->t($e->getMessage(), $e->params);
            }
        }
        try {
            $this->market()->own($this->player, (int) $veh['id'], true);
            $locked = null;
        } catch (GameError $e) {
            $locked = $this->i18n->t($e->getMessage(), $e->params);
        }
        $cat = $slot !== null ? Store::category($slot) : (string) (is_string($_GET['cat'] ?? null) ? $_GET['cat'] : '');
        $slots = [];
        foreach (array_keys($garage['options']) as $s) {
            $slots[Store::category($s)][] = $s;
        }
        $cats = array_values(array_intersect(Store::CATEGORIES, array_keys($slots)));
        return $v->render('panel/store_vehicle', [
            'veh' => $veh, 'garage' => $garage, 'cats' => $cats, 'cat' => in_array($cat, $cats, true) ? $cat : ($cats[0] ?? ''), 'slots' => $slots,
            'slot' => $slot, 'quote' => $quote, 'quoteError' => $quoteError, 'locked' => $locked,
            'cash' => $this->ledger()->balance($this->ledger()->account('player', $id, 'cash')),
        ]);
    }

    private function pagePanelWorkshop(View $v): string
    {
        $id = (int) $this->player['id'];
        $state = new VehicleState($this->db());
        $workshop = new Workshop($this->db(), $this->ledger());
        $driving = array_column(array_filter($state->forGame($id)), 'id');
        // Los suyos y los que tiene alquilados, primero los que conduce
        $q = $this->db()->prepare(
            "SELECT ve.*, m.name AS model_name, m.name_en AS model_name_en FROM vehicles ve LEFT JOIN vehicle_models m ON m.code = ve.model_code
             WHERE (ve.owner_type = 'player' AND ve.owner_id = ?) OR ve.renter_player_id = ? ORDER BY ve.kind, ve.id"
        );
        $q->execute([$id, $id]);
        $vehicles = array_map(static fn (array $r) => $r + ['quote' => $workshop->quote($r), 'log' => $state->history((int) $r['id'], 10), 'driving' => in_array($r['id'], $driving, true)], $q->fetchAll());
        usort($vehicles, static fn (array $a, array $b) => $b['driving'] <=> $a['driving']);
        return $v->render('panel/workshop', ['vehicles' => $vehicles, 'cash' => $this->ledger()->balance($this->ledger()->account('player', $id, 'cash'))]);
    }

    private function insurance(): Insurance
    {
        return new Insurance($this->db(), $this->ledger());
    }

    private function pagePanelInsurance(View $v): string
    {
        $id = (int) $this->player['id'];
        $insurance = $this->insurance();
        $driver = $insurance->driver($id);
        $insured = $insurance->policies($id);
        return $v->render('panel/insurance', $insurance->offers($id) + [
            'driver' => $driver, 'insured' => $insured, 'claims' => $insurance->claims($id), 'uninsured' => $insurance->uninsuredTrucks($id),
            'next' => Insurance::review($driver, $insured !== []), 'nextIfFiled' => Insurance::review(['claims' => $driver['claims'] + 1] + $driver, true),
            'cash' => $this->ledger()->balance($this->ledger()->account('player', $id, 'cash')),
        ]);
    }

    private function pagePanelLicenses(View $v): string
    {
        return $v->render('panel/licenses', [
            'licenses' => (new Licenses($this->db(), $this->ledger()))->catalog($this->player),
            'cash' => $this->ledger()->balance($this->ledger()->account('player', (int) $this->player['id'], 'cash')),
        ]);
    }

    private function pagePanelLedger(View $v): string
    {
        $cash = $this->ledger()->account('player', (int) $this->player['id'], 'cash');
        $rows = $this->ledger()->statement($cash, 200);
        $balance = $this->ledger()->balance($cash);
        // ingresos y gastos de los últimos 7 días reales y evolución del saldo (últimos 30 apuntes)
        $in = $out = 0;
        $since = time() - 7 * 86400;
        foreach ($rows as $r) {
            if (strtotime($r['created_at']) >= $since) {
                $r['amount_cents'] > 0 ? $in += (int) $r['amount_cents'] : $out += (int) $r['amount_cents'];
            }
        }
        $series = [];
        $running = $balance;
        foreach (array_slice($rows, 0, 30) as $r) {
            $series[] = $running;
            $running -= (int) $r['amount_cents'];
        }
        $series[] = $running;
        return $v->render('panel/ledger', ['cash' => $balance, 'rows' => $rows, 'in7' => $in, 'out7' => $out, 'series' => array_reverse($series)]);
    }

    private function pagePanelClient(View $v): string
    {
        $q = $this->db()->prepare('SELECT * FROM client_tokens WHERE user_id = ? ORDER BY id DESC');
        $q->execute([$this->player['user_id']]);
        $new = $_SESSION['new_token'] ?? null;
        unset($_SESSION['new_token']);
        $exe = (new \Ets2Economy\Domain\ClientRelease())->latest();
        return $v->render('panel/client', [
            'tokens' => $q->fetchAll(), 'newToken' => $new,
            'download' => $exe ? ['url' => '/downloads/' . $exe['file'], 'version' => $exe['version'], 'kb' => (int) ceil(filesize($exe['path']) / 1024)] : null,
            'home' => $this->city($this->player['residence_city']),
            'link' => (new GameLink($this->db()))->status((int) $this->player['id']),
        ]);
    }

    private function pagePanelDlc(View $v): string
    {
        $rows = $this->db()->query(
            "SELECT d.code, d.name, d.slug, COUNT(c.code) AS cities FROM dlcs d LEFT JOIN cities c ON c.dlc = d.code
             GROUP BY d.code, d.name, d.slug ORDER BY d.code NOT LIKE 'eut2\\_%', d.name"
        )->fetchAll();
        $dlcs = new Dlcs($this->db());
        $maps = $dlcs->mapCodes();
        $vehicle = $this->db()->query('SELECT code, name FROM vehicle_dlcs WHERE code NOT IN (SELECT code FROM dlcs) ORDER BY name')->fetchAll();
        $owned = (new Players($this->db()))->dlcs((int) $this->player['id']);
        foreach ([&$rows, &$vehicle] as &$list) {
            foreach ($list as &$r) {
                $r['owned'] = in_array($r['code'], $owned, true);
                $r['group'] = !isset($r['cities']) ? 'vehicle' : (in_array($r['code'], $maps, true) ? 'map' : 'other');
            }
            unset($r);
        }
        unset($list);
        return $v->render('panel/dlc', ['dlcs' => array_merge($rows, $vehicle), 'reported' => $owned !== [], 'syncedAt' => $dlcs->syncedAt((int) $this->player['id'])]);
    }

    private function pagePanelSettings(View $v): string
    {
        return $v->render('panel/settings', ['cities' => $this->citySelect(true)]);
    }

    // ------------------------------------------------------------------ POST

    private function post(): void
    {
        $in = $_POST;
        $back = $this->url($this->route, $this->params);
        try {
            switch ($this->route) {
                case 'register':
                    $auth = $this->auth();
                    $auth->throttle('register');
                    $auth->record('register', null, true);
                    $r = (new Players($this->db()))->register(
                        (string) ($in['email'] ?? ''), (string) ($in['password'] ?? ''), (string) ($in['display_name'] ?? ''),
                        (string) ($in['residence_city'] ?? ''), (int) $this->cfg['starting_cash_cents'], $this->i18n->lang,
                        !empty($this->cfg['pwned_check'])
                    );
                    $user = $auth->user($r['user_id']);
                    $auth->event($r['user_id'], 'registered');
                    $auth->sendVerification($user, $this->i18n->lang, (string) $this->cfg['base_url'], $this->verifyUrl(...), false);
                    Session::login($r['user_id'], (int) $user['session_epoch']);
                    Session::flash('ok', 'flash.welcome');
                    $this->redirect($this->url('panel'));
                    return;
                case 'login':
                    $this->postLogin($in);
                    return;
                case 'logout':
                    Session::logout();
                    $this->redirect($this->url('home'));
                    return;
                case 'password.forgot':
                    $this->auth()->requestPasswordReset((string) ($in['email'] ?? ''), $this->i18n->lang, (string) $this->cfg['base_url'],
                        fn (string $t) => $this->url('password.reset', ['slug' => $t]));
                    Session::flash('ok', 'flash.reset_sent');
                    $this->redirect($this->url('login'));
                    return;
                case 'password.reset':
                    $this->auth()->resetPassword($this->params['slug'], (string) ($in['new'] ?? ''), (string) ($in['repeat'] ?? ''), $this->i18n->lang);
                    Session::flash('ok', 'flash.password_reset');
                    $this->redirect($this->url('login'));
                    return;
            }
            if (!$this->player) {
                $this->redirect($this->url('login'));
                return;
            }
            $p = $this->player;
            switch ($this->route) {
                case 'panel.jobs':
                    $board = new JobBoard($this->db(), $this->ledger());
                    $action = $in['action'] ?? '';
                    if ($action === 'accept') {
                        $board->accept($p, (int) ($in['job'] ?? 0));
                        Session::flash('ok', 'flash.job_accepted');
                    } elseif ($action === 'abandon') {
                        $board->abandon($p);
                        Session::flash('info', 'flash.job_abandoned');
                    }
                    break;
                case 'panel.travel':
                    $to = (string) ($in['to'] ?? '');
                    if (($in['action'] ?? '') === 'home') {
                        $to = $p['residence_city'];
                    }
                    // Desde la página de una tienda se vuelve a ella
                    if (preg_match('#^/(es|en)/[a-z0-9/-]*$#', (string) ($in['back'] ?? ''))) {
                        $back = $in['back'];
                    }
                    if (($in['action'] ?? '') === 'cancel') {
                        (new Travel($this->db(), $this->ledger()))->cancel((int) $p['id']);
                        Session::flash('info', 'flash.empty_trip_cancelled');
                        break;
                    }
                    $r = (new Travel($this->db(), $this->ledger()))->go($p, $to, (string) ($in['mode'] ?? ''));
                    Session::flash('ok', $r['mode'] === 'truck' ? 'flash.empty_trip' : 'flash.travelled', [
                        'city' => $this->i18n->lang === 'en' ? $r['to']['name_en'] : $r['to']['name'],
                        'cost' => $this->i18n->money($r['cost_cents']), 'time' => $this->i18n->duration($r['duration_min']),
                    ]);
                    break;
                case 'market':
                case 'market.dealer':
                case 'market.shop':
                case 'market.players':
                case 'listing':
                    $market = $this->market();
                    $delivery = ($in['delivery'] ?? '') === 'tow' ? 'tow' : 'pickup';
                    if (($in['action'] ?? '') === 'buy_new') {
                        $id = $market->buyNew($p, (int) ($in['config'] ?? 0), $delivery);
                        Session::flash('ok', 'flash.vehicle_bought');
                    } elseif (($in['action'] ?? '') === 'rent_listing') {
                        $id = $market->rentListing($p, (int) ($in['listing'] ?? 0), null, $delivery);
                        Session::flash('ok', 'flash.vehicle_rented');
                    } else {
                        $id = $market->buyListing($p, (int) ($in['listing'] ?? 0), $delivery);
                        Session::flash('ok', 'flash.vehicle_bought_used');
                    }
                    $back = $this->url('panel.vehicle', ['slug' => $id]);
                    break;
                case 'panel.fleet':
                case 'panel.vehicle':
                    if ($this->postRental($p, $in)) {
                        $back = $this->url('panel.fleet');
                        break;
                    }
                    $market = $this->market();
                    $vid = (int) ($in['vehicle'] ?? 0);
                    switch ($in['action'] ?? '') {
                        case 'sell_dealer':
                            $paid = $market->sellToDealer($p, $vid);
                            Session::flash('ok', 'flash.vehicle_sold_dealer', ['amount' => $this->i18n->money($paid)]);
                            $back = $this->url('panel.fleet');
                            break;
                        case 'list':
                            $market->listPrivate($p, $vid, self::cents((string) ($in['price'] ?? '')), (string) ($in['description'] ?? ''),
                                self::cents((string) ($in['rent'] ?? '')));
                            Session::flash('ok', 'flash.vehicle_listed');
                            break;
                        case 'withdraw':
                            $market->withdraw($p, (int) ($in['listing'] ?? 0));
                            Session::flash('ok', 'flash.vehicle_withdrawn');
                            break;
                        case 'tow':
                            Session::flash('ok', 'flash.vehicle_towed', ['amount' => $this->i18n->money($market->tow($p, $vid))]);
                            break;
                        case 'drive':
                            (new VehicleState($this->db()))->drive((int) $p['id'], $vid);
                            Session::flash('ok', 'flash.vehicle_drive');
                            break;
                        case 'park':
                            (new VehicleState($this->db()))->park((int) $p['id'], ($in['kind'] ?? '') === 'trailer' ? 'trailer' : 'truck');
                            Session::flash('ok', 'flash.vehicle_park');
                            break;
                        default:
                            throw new NotFound();
                    }
                    break;
                case 'panel.leasing':
                    $type = isset($in['config']) ? 'config' : 'listing';
                    $asset = (int) ($in[$type] ?? 0);
                    $lender = is_string($in['lender'] ?? null) ? $in['lender'] : '';
                    $delivery = ($in['delivery'] ?? '') === 'tow' ? 'tow' : 'pickup';
                    $back .= '?' . $type . '=' . $asset . ($delivery === 'tow' ? '&delivery=tow' : '');
                    $id = $type === 'config' ? $this->market()->rentNew($p, $asset, $lender, $delivery) : $this->market()->rentListing($p, $asset, $lender, $delivery);
                    Session::flash('ok', 'flash.lease_signed', ['name' => Lenders::ALL[$lender]['name'] ?? '']);
                    $back = $this->url('panel.fleet');
                    break;
                case 'panel.bank':
                    $type = isset($in['config']) ? 'config' : 'listing';
                    $asset = (int) ($in[$type] ?? 0);
                    $back .= '?' . http_build_query([$type => $asset, 'down' => (string) ($in['down'] ?? ''), 'term' => (int) ($in['term'] ?? 0)]
                        + (($in['delivery'] ?? '') === 'tow' ? ['delivery' => 'tow'] : []));
                    $loan = $this->loans()->buy($p, $type, $asset, self::cents((string) ($in['down'] ?? '')), (int) ($in['term'] ?? 0),
                        ($in['delivery'] ?? '') === 'tow' ? 'tow' : 'pickup');
                    Session::flash('ok', 'flash.loan_signed');
                    $back = $this->url('panel.loan', ['slug' => $loan]);
                    break;
                case 'panel.loan':
                    if (($in['action'] ?? '') === 'cancel') {
                        $this->loans()->cancel($p, (int) $this->params['slug']);
                        Session::flash('ok', 'flash.loan_cancelled');
                    } else {
                        $this->loans()->amortize($p, (int) $this->params['slug'], self::cents((string) ($in['amount'] ?? '')), ($in['mode'] ?? '') === 'term');
                        Session::flash('ok', 'flash.loan_amortized');
                    }
                    break;
                case 'panel.store.vehicle':
                    $store = new Store($this->db(), $this->ledger());
                    $vid = (int) $this->params['slug'];
                    $slot = is_string($in['slot'] ?? null) ? $in['slot'] : '';
                    $back .= '?slot=' . rawurlencode($slot);
                    if (($in['action'] ?? '') === 'remove') {
                        $store->remove($p, $vid, $slot);
                        Session::flash('ok', 'flash.part_removed');
                    } else {
                        $q = $store->buy($p, $vid, (int) ($in['part'] ?? 0), is_string($in['colour'] ?? null) ? $in['colour'] : null, (int) ($in['total'] ?? -1));
                        Session::flash('ok', 'flash.part_installed', ['amount' => $this->i18n->money($q['total'])]);
                    }
                    break;
                case 'panel.garages':
                    if (!$this->postRental($p, $in)) {
                        $this->postGarage($p, $in);
                    }
                    break;
                case 'panel.insurance':
                    $insurance = $this->insurance();
                    switch ($in['action'] ?? '') {
                        case 'buy':
                            $insurance->buy((int) $p['id'], (string) ($in['product'] ?? ''), isset($in['vehicle']) ? (int) $in['vehicle'] : null);
                            Session::flash('ok', 'flash.ins_bought');
                            break;
                        case 'renew':
                            $insurance->setAutoRenew((int) $p['id'], (int) ($in['policy'] ?? 0), !empty($in['on']));
                            Session::flash('ok', 'flash.saved');
                            break;
                        case 'file':
                            $paid = $insurance->decide((int) $p['id'], (int) ($in['claim'] ?? 0), true);
                            Session::flash('ok', 'flash.ins_paid', ['amount' => $this->i18n->money($paid)]);
                            break;
                        case 'waive':
                            $insurance->decide((int) $p['id'], (int) ($in['claim'] ?? 0), false);
                            Session::flash('info', 'flash.ins_waived');
                            break;
                        default:
                            throw new NotFound();
                    }
                    break;
                case 'panel.licenses':
                    (new Licenses($this->db(), $this->ledger()))->buy($p, (string) ($in['code'] ?? ''));
                    Session::flash('ok', 'flash.license_bought');
                    break;
                case 'panel.workshop':
                    $workshop = new Workshop($this->db(), $this->ledger());
                    $vid = (int) ($in['vehicle'] ?? 0);
                    $part = (string) ($in['part'] ?? '');
                    $action = (string) ($in['action'] ?? '');
                    $paid = match ($action) {
                        'repair' => $workshop->repair($p, $vid, $part === '' ? null : $part),
                        'renew' => $workshop->renew($p, $vid, $part),
                        'service' => $workshop->service($p, $vid),
                        default => throw new NotFound(),
                    };
                    Session::flash('ok', 'flash.workshop_' . $action, ['amount' => $this->i18n->money($paid)]);
                    break;
                case 'panel.client':
                    if (($in['action'] ?? '') === 'revoke') {
                        $this->db()->prepare('UPDATE client_tokens SET revoked_at = NOW() WHERE id = ? AND user_id = ? AND revoked_at IS NULL')
                            ->execute([(int) ($in['id'] ?? 0), $p['user_id']]);
                    } else {
                        $token = bin2hex(random_bytes(32));
                        $label = trim((string) ($in['label'] ?? '')) ?: 'PC';
                        $this->db()->prepare('INSERT INTO client_tokens (user_id, token_hash, label) VALUES (?, ?, ?)')
                            ->execute([$p['user_id'], hash('sha256', $token), mb_substr($label, 0, 60)]);
                        $_SESSION['new_token'] = $token;
                    }
                    break;
                case 'panel.dlc':
                    (new Players($this->db()))->setDlcs((int) $p['id'], array_map('strval', (array) ($in['dlc'] ?? [])));
                    Session::flash('ok', 'flash.saved');
                    break;
                case 'panel.settings':
                    $acc = new Accounts($this->db(), self::avatarDir());
                    $uid = (int) $p['user_id'];
                    switch ($in['action'] ?? '') {
                        case 'game_path':
                            $acc->setGameProfilePath($uid, (string) ($in['game_profile_path'] ?? ''));
                            Session::flash('ok', 'flash.saved');
                            break;
                        case 'avatar':
                            $acc->setAvatar($uid, $_FILES['avatar'] ?? []);
                            Session::flash('ok', 'flash.avatar_saved');
                            break;
                        case 'avatar_remove':
                            $acc->removeAvatar($uid);
                            Session::flash('ok', 'flash.saved');
                            break;
                        case 'restart':
                            if (empty($in['confirm'])) {
                                throw new GameError('err.restart_confirm');
                            }
                            $this->auth()->requirePassword($this->auth()->user($uid), (string) ($in['password'] ?? ''));
                            (new Restart($this->db(), $this->ledger()))->run((int) $p['id'], (string) ($in['residence_city'] ?? ''), (int) $this->cfg['starting_cash_cents']);
                            $this->auth()->event($uid, 'restarted');
                            Session::flash('ok', 'flash.restarted');
                            $back = $this->url('panel');
                            break;
                        case 'delete':
                            $user = $this->auth()->user($uid);
                            $this->auth()->requirePassword($user, (string) ($in['password'] ?? ''));
                            if (Auth::hasTotp($user) && !$this->auth()->verifySecondFactor($user, (string) ($in['code'] ?? ''))) {
                                throw new GameError('err.2fa_code');
                            }
                            $acc->delete($uid, (string) ($in['password'] ?? ''), !empty($in['confirm']));
                            Session::logout();
                            Session::flash('info', 'flash.account_deleted');
                            $this->redirect($this->url('home'));
                            return;
                        default:
                            $lang = in_array($in['locale'] ?? '', Routes::LANGS, true) ? $in['locale'] : 'es';
                            $before = $this->auth()->user($uid);
                            $acc->updateProfile($uid, (string) ($in['display_name'] ?? ''), (string) ($in['email'] ?? ''), $lang, (string) ($in['password'] ?? ''));
                            if ($this->auth()->user($uid)['email'] !== $before['email']) {
                                $this->auth()->emailChanged($before, $lang, (string) $this->cfg['base_url'], $this->verifyUrl(...));
                                Session::flash('info', 'flash.email_changed');
                            }
                            Session::flash('ok', 'flash.saved');
                            $back = Routes::path('panel.settings', $lang);
                    }
                    break;
                case 'panel.security':
                    if (($in['action'] ?? '') === 'password') {
                        $acc = new Accounts($this->db(), self::avatarDir());
                        $uid = (int) $p['user_id'];
                        $this->auth()->requirePassword($this->auth()->user($uid), (string) ($in['current'] ?? ''));
                        $acc->changePassword($uid, (string) ($in['current'] ?? ''), (string) ($in['new'] ?? ''), (string) ($in['repeat'] ?? ''),
                            !empty($this->cfg['pwned_check']));
                        // se cierran las demás sesiones; esta sigue abierta
                        Session::setEpoch($this->auth()->passwordChanged($this->auth()->user($uid), $this->i18n->lang));
                        Session::flash('ok', 'flash.password_saved');
                    } else {
                        $this->postSecurity($in);
                    }
                    break;
                default:
                    throw new NotFound();
            }
        } catch (GameError $e) {
            Session::flash('error', $e->getMessage(), $e->params);
            Session::keepOld($in);
        }
        $this->redirect($back);
    }

    /** Devolver lo alquilado o decidir si se renueva, sea vehículo o garaje. @return bool false si la acción es otra */
    private function postRental(array $p, array $in): bool
    {
        $id = (int) ($in['rental'] ?? 0);
        switch ($in['action'] ?? '') {
            case 'rental_return':
                $this->rentals()->giveBack($p, $id);
                Session::flash('ok', 'flash.rental_returned');
                return true;
            case 'rental_notice':
                $this->rentals()->setNotice($p, $id, true);
                Session::flash('ok', 'flash.rental_notice');
                return true;
            case 'rental_renew':
                $this->rentals()->setNotice($p, $id, false);
                Session::flash('ok', 'flash.rental_renew');
                return true;
        }
        return false;
    }

    private function postGarage(array $p, array $in): void
    {
        $garages = $this->garages();
        $id = (int) ($in['garage'] ?? 0);
        $listing = (int) ($in['listing'] ?? 0);
        switch ($in['action'] ?? '') {
            case 'buy':
            case 'rent':
                $garages->take($p, (string) ($in['city'] ?? ''), $in['action'] === 'rent');
                Session::flash('ok', $in['action'] === 'rent' ? 'flash.garage_rented' : 'flash.garage_bought');
                break;
            case 'buy_listing':
            case 'rent_listing':
                $garages->takeListing($p, $listing, $in['action'] === 'rent_listing');
                Session::flash('ok', $in['action'] === 'rent_listing' ? 'flash.garage_rented' : 'flash.garage_bought');
                break;
            case 'upgrade':
                $garages->upgrade($p, $id);
                Session::flash('ok', 'flash.garage_upgraded');
                break;
            case 'sell_system':
                Session::flash('ok', 'flash.garage_sold', ['amount' => $this->i18n->money($garages->sellToSystem($p, $id))]);
                break;
            case 'list':
                $garages->list($p, $id, self::cents((string) ($in['price'] ?? '')), self::cents((string) ($in['rent'] ?? '')), (string) ($in['description'] ?? ''));
                Session::flash('ok', 'flash.vehicle_listed');
                break;
            case 'withdraw':
                $garages->withdraw($p, $listing);
                Session::flash('ok', 'flash.vehicle_withdrawn');
                break;
            default:
                throw new NotFound();
        }
    }

    /** Importe escrito por el jugador ("45.000", "45000,50", "45 000 €") a céntimos. */
    public static function cents(string $s): int
    {
        $s = preg_replace('/[^\d,.]/', '', $s) ?? '';
        if (preg_match('/^(.*)[,.](\d{1,2})$/', $s, $m)) {
            return (int) (preg_replace('/\D/', '', $m[1]) ?: '0') * 100 + (int) str_pad($m[2], 2, '0');
        }
        return (int) (preg_replace('/\D/', '', $s) ?: '0') * 100;
    }

    /**
     * Entrar: contraseña y, si la cuenta tiene la verificación en dos pasos, después el código (action=2fa).
     * Los fallos cuentan para el límite por IP y por cuenta.
     */
    private function postLogin(array $in): void
    {
        $auth = $this->auth();
        $action = $in['action'] ?? '';
        if ($action === 'cancel') {
            Session::clearPending2fa();
            $this->redirect($this->url('login'));
            return;
        }
        if ($action === '2fa') {
            $uid = Session::pending2fa();
            if ($uid === null) {
                Session::flash('error', 'err.2fa_expired');
                $this->redirect($this->url('login'));
                return;
            }
            $user = $auth->user($uid);
            if (!$auth->verifySecondFactor($user, (string) ($in['code'] ?? ''))) {
                Session::failPending2fa();
                throw new GameError('err.2fa_code');
            }
            $auth->loginSucceeded($user, 'login_2fa');
            Session::login($uid, (int) $user['session_epoch']);
            $left = $auth->recoveryCodesLeft($uid);
            if ($left <= 3) {
                Session::flash('info', 'flash.recovery_low', ['n' => $left]);
            }
            $this->redirect($this->url('panel'));
            return;
        }
        $user = $auth->checkPassword((string) ($in['email'] ?? ''), (string) ($in['password'] ?? ''));
        if (Auth::hasTotp($user)) {
            Session::startPending2fa((int) $user['id']);
            $this->redirect($this->url('login'));
            return;
        }
        $auth->loginSucceeded($user);
        Session::login((int) $user['id'], (int) $user['session_epoch']);
        $this->redirect($this->url('panel'));
    }

    /** Panel > Seguridad: activar y desactivar la verificación en dos pasos, códigos, sesiones y correo. */
    private function postSecurity(array $in): void
    {
        $auth = $this->auth();
        $user = $auth->user((int) $this->player['user_id']);
        $password = (string) ($in['password'] ?? '');
        $code = (string) ($in['code'] ?? '');
        switch ($in['action'] ?? '') {
            case 'totp_start':
                // el secreto vive en la sesión hasta que se confirma con un código bueno
                $_SESSION['totp_setup'] = Totp::newSecret();
                break;
            case 'totp_cancel':
                unset($_SESSION['totp_setup']);
                break;
            case 'totp_enable':
                $secret = $_SESSION['totp_setup'] ?? throw new GameError('err.2fa_expired');
                $_SESSION['recovery_codes'] = $auth->enableTotp($user, $secret, $code, $password);
                unset($_SESSION['totp_setup']);
                Session::setEpoch($auth->sessionEpoch((int) $user['id']) ?? 0);
                Session::flash('ok', 'flash.2fa_enabled');
                break;
            case 'totp_disable':
                $auth->disableTotp($user, $password, $code);
                Session::flash('ok', 'flash.2fa_disabled');
                break;
            case 'recovery':
                $_SESSION['recovery_codes'] = $auth->regenerateRecoveryCodes($user, $password, $code);
                Session::flash('ok', 'flash.recovery_new');
                break;
            case 'logout_all':
                $auth->requirePassword($user, $password);
                $auth->event((int) $user['id'], 'logout_all');
                Session::setEpoch($auth->bumpEpoch((int) $user['id']));
                Session::flash('ok', 'flash.logout_all');
                break;
            case 'verify_email':
                if (empty($user['email_verified_at'])) {
                    $auth->sendVerification($user, $this->i18n->lang, (string) $this->cfg['base_url'], $this->verifyUrl(...));
                }
                Session::flash('ok', 'flash.verify_sent');
                break;
            default:
                throw new NotFound();
        }
    }

    private function verifyUrl(string $token): string
    {
        return $this->url('email.verify', ['slug' => $token]);
    }

    // ------------------------------------------------------------------ utilidades

    public static function avatarDir(): string
    {
        return dirname(__DIR__, 2) . '/public/uploads/avatars';
    }

    private function view(): View
    {
        return new View($this->i18n, (string) $this->cfg['base_url'], $this->route, $this->params, $this->player,
            Session::takeFlash(), Session::takeOld());
    }

    private function url(string $route, array $params = []): string
    {
        return Routes::path($route, $this->i18n->lang, $params);
    }

    private function city(string $code): array
    {
        $q = $this->db()->prepare('SELECT c.*, co.name AS country, co.name_en AS country_en FROM cities c JOIN countries co ON co.code = c.country_code WHERE c.code = ?');
        $q->execute([$code]);
        return $q->fetch() ?: throw new NotFound();
    }

    /** Ciudades agrupadas por país (nombre localizado), para selectores. */
    /** @param bool $home solo las que valen como residencia: ETS2 no deja empezar donde no hay garaje */
    private function citySelect(bool $home = false): array
    {
        $en = $this->i18n->lang === 'en';
        $rows = $this->db()->query(
            'SELECT c.code, c.name, c.name_en, c.dlc, c.lat, c.lon, c.garage_price_cents, co.name AS country, co.name_en AS country_en
             FROM cities c JOIN countries co ON co.code = c.country_code' . ($home ? ' WHERE c.has_garage = 1' : '')
        )->fetchAll();
        $coll = $this->collator();
        usort($rows, static fn ($a, $b) => $coll->compare($en ? $a['country_en'] : $a['country'], $en ? $b['country_en'] : $b['country'])
            ?: $coll->compare($en ? $a['name_en'] : $a['name'], $en ? $b['name_en'] : $b['name']));
        $out = [];
        foreach ($rows as $r) {
            $out[$en ? $r['country_en'] : $r['country']][] = $r;
        }
        return $out;
    }

    /** Orden alfabético según el idioma (intl si está; si no, sin acentos). */
    private function collator(): object
    {
        if (class_exists(\Collator::class)) {
            return new \Collator($this->i18n->lang);
        }
        return new class {
            public function compare(string $a, string $b): int
            {
                $f = static fn (string $s) => strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s));
                return strcmp($f($a), $f($b));
            }
        };
    }

    private function redirect(string $to, int $status = 303): void
    {
        header('Location: ' . $to, true, $status);
    }

    private function notFound(): void
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        $this->i18n ??= new I18n('es');
        $this->route = 'notfound';
        $v = new View($this->i18n, (string) $this->cfg['base_url'], 'notfound', [], $this->player, [], []);
        echo $v->render('notfound');
    }

    /**
     * Páginas con parámetro que se enlazan una a una (fichas públicas). Lo usan el mapa web y sitemap.xml:
     * una ruta pública nueva con {slug} se añade aquí para que aparezca en los dos.
     * Cada fila: slug, name, name_en y group / group_en para agrupar en el mapa web.
     */
    private function dynamicPages(): array
    {
        $db = $this->db();
        return [
            'city' => $db->query('SELECT c.slug, c.name, c.name_en, co.name AS `group`, co.name_en AS group_en
                                  FROM cities c JOIN countries co ON co.code = c.country_code ORDER BY c.slug')->fetchAll(),
            'company' => $db->query("SELECT slug, name, name AS name_en, '' AS `group`, '' AS group_en FROM companies ORDER BY name")->fetchAll(),
            'lender' => array_map(static fn ($code, $l) => ['slug' => $code, 'name' => $l['name'], 'name_en' => $l['name'], 'group' => '', 'group_en' => ''],
                array_keys(Lenders::ALL), Lenders::ALL),
            'vehicle' => $db->query("SELECT slug, CONCAT(brand, ' ', name) AS name, CONCAT(brand, ' ', name_en) AS name_en,
                                     kind AS `group`, kind AS group_en FROM vehicle_models ORDER BY kind = 'bus', kind, brand, sort")->fetchAll(),
            // Los concesionarios uno a uno (casi mil) no van: se llega a ellos desde su marca o su ciudad
            'market.brand' => $db->query("SELECT DISTINCT brand_slug AS slug, brand AS name, brand AS name_en, '' AS `group`, '' AS group_en
                                          FROM dealerships WHERE kind = 'official' ORDER BY brand")->fetchAll(),
            'market.shop' => $db->query("SELECT d.slug, d.name, d.name AS name_en, '' AS `group`, '' AS group_en FROM dealerships d WHERE d.kind = 'used' ORDER BY d.city_code")->fetchAll(),
        ];
    }

    /** Mapa web: todas las páginas por secciones, generado desde Routes::ALL para que crezca solo. */
    private function pageSitemap(View $v): string
    {
        $dynamic = $this->dynamicPages();
        $coll = $this->collator();
        $sections = array_fill_keys(Routes::CATEGORIES, []);
        foreach (Routes::ALL as $name => $r) {
            if (!isset($r['cat'])) {
                continue;
            }
            $hasParam = str_contains($r['es'], '{');
            if ($hasParam && !isset($dynamic[$name])) {
                continue; // páginas privadas con parámetro (p. ej. un vehículo propio): no se listan
            }
            $item = ['route' => $name, 'groups' => []];
            if ($hasParam && !$dynamic[$name]) {
                continue; // aún no hay fichas (p. ej. ninguna empresa)
            }
            if ($hasParam) {
                foreach ($dynamic[$name] as $row) {
                    $g = $name === 'vehicle' ? $this->i18n->t('sitemap.kind.' . $row['group']) : $v->name($row, 'group');
                    $item['groups'][$g][] = $row;
                }
                if ($name === 'city') {
                    uksort($item['groups'], [$coll, 'compare']);
                    foreach ($item['groups'] as &$list) {
                        usort($list, fn ($a, $b) => $coll->compare($v->name($a), $v->name($b)));
                    }
                    unset($list);
                }
            }
            $sections[$r['cat']][] = $item;
        }
        return $v->render('sitemap', ['sections' => array_filter($sections)]);
    }

    private function sitemap(): void
    {
        $base = rtrim((string) $this->cfg['base_url'], '/');
        $urls = [];
        foreach (Routes::ALL as $name => $r) {
            if (!empty($r['sitemap'])) {
                $urls[] = [$name, []];
            }
        }
        foreach ($this->dynamicPages() as $route => $rows) {
            foreach ($rows as $row) {
                $urls[] = [$route, ['slug' => $row['slug']]];
            }
        }
        header('Content-Type: application/xml; charset=utf-8');
        $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
        foreach ($urls as [$name, $params]) {
            foreach (Routes::LANGS as $lang) {
                $x .= '  <url><loc>' . htmlspecialchars($base . Routes::path($name, $lang, $params)) . '</loc>';
                foreach (Routes::LANGS as $alt) {
                    $x .= '<xhtml:link rel="alternate" hreflang="' . $alt . '" href="' . htmlspecialchars($base . Routes::path($name, $alt, $params)) . '"/>';
                }
                $x .= '</url>' . "\n";
            }
        }
        echo $x . '</urlset>' . "\n";
    }
}
