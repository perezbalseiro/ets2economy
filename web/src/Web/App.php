<?php
declare(strict_types=1);

namespace Ets2Economy\Web;

use Ets2Economy\Domain\Accounts;
use Ets2Economy\Domain\Activity;
use Ets2Economy\Domain\GameError;
use Ets2Economy\Domain\Geo;
use Ets2Economy\Domain\JobBoard;
use Ets2Economy\Domain\Ledger;
use Ets2Economy\Domain\Licenses;
use Ets2Economy\Domain\MapProjection;
use Ets2Economy\Domain\Players;
use Ets2Economy\Domain\Travel;
use Ets2Economy\Domain\VehicleCatalog;
use Ets2Economy\Domain\VehicleMarket;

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
             LEFT JOIN (SELECT city, COUNT(DISTINCT company) AS n FROM (SELECT city_code AS city, owner_company_id AS company FROM garages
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

    public function handle(string $method, string $path, array $server): void
    {
        $https = ($server['HTTPS'] ?? '') === 'on' || ($server['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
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
        if ($m === null) {
            $this->notFound();
            return;
        }
        [$this->route, $this->params] = $m;

        Session::start($https);
        if ($uid = Session::userId()) {
            $this->player = (new Players($this->db()))->byUser($uid);
            if (!$this->player) {
                Session::logout();
            }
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

    // ------------------------------------------------------------------ GET

    private function page(): void
    {
        $private = str_starts_with($this->route, 'panel');
        if ($private && !$this->player) {
            Session::flash('info', 'flash.login_needed');
            $this->redirect($this->url('login'));
            return;
        }
        if (in_array($this->route, ['login', 'register'], true) && $this->player) {
            $this->redirect($this->url('panel'));
            return;
        }
        $method = 'page' . str_replace('.', '', ucwords($this->route, '.'));
        $view = $this->view();
        $html = $this->$method($view);
        header('Content-Type: text/html; charset=utf-8');
        if ($private || in_array($this->route, ['login', 'register'], true)) {
            header('Cache-Control: no-store');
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
        foreach ($activity->activeJobs() as $j) {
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
            'cargos' => $this->db()->query('SELECT * FROM cargo_types ORDER BY rate_cents_km')->fetchAll(),
        ]);
    }

    private function pageCities(View $v): string
    {
        $rows = $this->db()->query(
            "SELECT c.*, co.name AS country, co.name_en AS country_en, co.code AS country_code, d.name AS dlc_name,
                    c.garage_slots, COALESCE(g.n, 0) AS garages, COALESCE(e.n, 0) AS companies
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
        $g = $this->db()->prepare('SELECT c.name, c.name_en, c.slug, g.size FROM garages g JOIN cities c ON c.code = g.city_code WHERE g.owner_company_id = ?');
        $g->execute([$company['id']]);
        return $v->render('company', ['company' => $company, 'garages' => $g->fetchAll()]);
    }

    private function pageMarket(View $v): string
    {
        $market = $this->market();
        $market->restockDealer();
        $kind = in_array($_GET['kind'] ?? '', ['truck', 'trailer'], true) ? $_GET['kind'] : null;
        return $v->render('market', [
            'kind' => $kind,
            'dealer' => $market->listings('system', $kind),
            'private' => $market->listings('private', $kind),
            'models' => array_filter((new VehicleCatalog($this->db()))->models($kind), static fn ($m) => $m['sold_new'] && $m['kind'] !== 'bus'),
            'cash' => $this->player ? $this->ledger()->balance($this->ledger()->account('player', (int) $this->player['id'], 'cash')) : null,
        ]);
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
            'parts' => $cat->partsBySlot($model['code']),
            'used' => array_values(array_filter($this->market()->listings(null, $model['kind']), static fn ($l) => $l['model_code'] === $model['code'])),
            'cash' => $this->player ? $this->ledger()->balance($this->ledger()->account('player', (int) $this->player['id'], 'cash')) : null,
        ]);
    }

    private function listings(?string $city = null): array
    {
        return $this->market()->listings(null, null, $city);
    }

    private function market(): VehicleMarket
    {
        return new VehicleMarket($this->db(), $this->ledger());
    }

    private function pageRegister(View $v): string
    {
        return $v->render('register', ['cities' => $this->citySelect()]);
    }

    private function pageLogin(View $v): string
    {
        return $v->render('login');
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
        ]);
    }

    private function pagePanelJobs(View $v): string
    {
        $p = $this->player;
        $board = new JobBoard($this->db(), $this->ledger());
        $players = new Players($this->db());
        $owned = $players->licenses((int) $p['id']);
        $offers = $board->offersIn($p['current_city']);
        $hasCap = in_array(Licenses::REQUIRED_FOR_JOBS, $owned, true);
        foreach ($offers as &$o) {
            $o['locked'] = !$hasCap ? 'cap' : (!in_array($o['required_license'], $owned, true) ? 'license'
                : (!$players->canUseDlc((int) $p['id'], $o['to_dlc']) ? 'dlc' : null));
        }
        unset($o);
        $job = $board->active((int) $p['id']);
        return $v->render('panel/jobs', [
            'offers' => $offers,
            'has_cap' => $hasCap,
            'job' => $job,
            'city' => $this->city($p['current_city']),
            'simulate' => !empty($this->cfg['alpha_simulation']),
            'eta' => $job ? (int) ceil($job['distance_km'] / JobBoard::AVG_KMH * 60) : 0,
        ]);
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
        ]);
    }

    private function pagePanelFleet(View $v): string
    {
        return $v->render('panel/fleet', [
            'fleet' => $this->market()->fleet((int) $this->player['id']),
            'cash' => $this->ledger()->balance($this->ledger()->account('player', (int) $this->player['id'], 'cash')),
        ]);
    }

    private function pagePanelVehicle(View $v): string
    {
        $market = $this->market();
        $veh = $market->vehicle((int) $this->params['slug']);
        if (!$veh || $veh['owner_type'] !== 'player' || (int) $veh['owner_id'] !== (int) $this->player['id']) {
            throw new NotFound();
        }
        $installed = $market->installed((int) $veh['id']);
        $units = array_column($installed, 'unit');
        $players = new Players($this->db());
        $options = [];
        foreach ((new VehicleCatalog($this->db()))->partsBySlot((string) $veh['model_code']) as $slot => $parts) {
            foreach ($parts as $p) {
                $p['fits'] = !$p['suitable_for'] || array_intersect(explode(',', $p['suitable_for']), $units);
                $p['dlc_ok'] = $players->canUseDlc((int) $this->player['id'], $p['dlc']);
                $options[$slot][] = $p;
            }
        }
        $listed = $this->db()->prepare("SELECT COUNT(*) FROM vehicle_listings WHERE vehicle_id = ? AND status = 'active'");
        $listed->execute([$veh['id']]);
        $history = $this->db()->prepare('SELECT * FROM vehicle_transfers WHERE vehicle_id = ? ORDER BY id DESC');
        $history->execute([$veh['id']]);
        return $v->render('panel/vehicle', [
            'veh' => $veh,
            'installed' => $installed,
            'options' => $options,
            'listed' => (int) $listed->fetchColumn() > 0,
            'offer' => VehicleMarket::dealerOffer((int) $veh['new_value_cents'], (int) $veh['odometer_km'], VehicleMarket::wear($veh)),
            'history' => $history->fetchAll(),
            'cash' => $this->ledger()->balance($this->ledger()->account('player', (int) $this->player['id'], 'cash')),
        ]);
    }

    private function licenses(): Licenses
    {
        return new Licenses($this->db(), $this->ledger(), $this->cfg['exam_km'] ?? null);
    }

    private function pagePanelLicenses(View $v): string
    {
        $lic = $this->licenses();
        $pid = (int) $this->player['id'];
        return $v->render('panel/licenses', [
            'licenses' => $lic->catalog($this->player),
            'exam' => $lic->activeExam($pid),
            'exam_history' => array_combine(Licenses::EXAM_LICENSES, array_map(fn ($c) => $lic->examHistory($pid, $c), Licenses::EXAM_LICENSES)),
            'exam_km' => $this->cfg['exam_km'] ?? Licenses::EXAM_KM,
            'simulate' => !empty($this->cfg['alpha_simulation']),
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
        return $v->render('panel/client', ['tokens' => $q->fetchAll(), 'newToken' => $new]);
    }

    private function pagePanelSettings(View $v): string
    {
        return $v->render('panel/settings');
    }

    // ------------------------------------------------------------------ POST

    private function post(): void
    {
        $in = $_POST;
        $back = $this->url($this->route, $this->params);
        try {
            switch ($this->route) {
                case 'register':
                    $this->limitAttempts();
                    $r = (new Players($this->db()))->register(
                        (string) ($in['email'] ?? ''), (string) ($in['password'] ?? ''), (string) ($in['display_name'] ?? ''),
                        (string) ($in['residence_city'] ?? ''), (int) $this->cfg['starting_cash_cents'], $this->i18n->lang
                    );
                    Session::login($r['user_id']);
                    Session::flash('ok', 'flash.welcome');
                    $this->redirect($this->url('panel'));
                    return;
                case 'login':
                    $this->limitAttempts();
                    $q = $this->db()->prepare('SELECT id, password_hash FROM users WHERE email = ?');
                    $q->execute([strtolower(trim((string) ($in['email'] ?? '')))]);
                    $u = $q->fetch();
                    if (!$u || !password_verify((string) ($in['password'] ?? ''), $u['password_hash'])) {
                        throw new GameError('err.login');
                    }
                    Session::login((int) $u['id']);
                    $this->redirect($this->url('panel'));
                    return;
                case 'logout':
                    Session::logout();
                    $this->redirect($this->url('home'));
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
                    } elseif ($action === 'simulate' && !empty($this->cfg['alpha_simulation'])) {
                        $job = $board->active((int) $p['id']) ?? throw new GameError('err.job_none');
                        $r = $board->deliver($p, (int) ceil($job['distance_km'] / JobBoard::AVG_KMH * 60) + 45 * intdiv((int) $job['distance_km'], 290));
                        Session::flash('ok', $r['late'] ? 'flash.job_delivered_late' : 'flash.job_delivered', ['pay' => $this->i18n->money($r['pay_cents'])]);
                        $back = $this->url('panel');
                    }
                    break;
                case 'panel.travel':
                    $to = (string) ($in['to'] ?? '');
                    if (($in['action'] ?? '') === 'home') {
                        $to = $p['residence_city'];
                    }
                    $r = (new Travel($this->db(), $this->ledger()))->go($p, $to, (string) ($in['mode'] ?? ''));
                    Session::flash('ok', 'flash.travelled', [
                        'city' => $this->i18n->lang === 'en' ? $r['to']['name_en'] : $r['to']['name'],
                        'cost' => $this->i18n->money($r['cost_cents']), 'time' => $this->i18n->duration($r['duration_min']),
                    ]);
                    break;
                case 'market':
                case 'vehicle':
                    $market = $this->market();
                    if (($in['action'] ?? '') === 'buy_new') {
                        $id = $market->buyNew($p, (int) ($in['config'] ?? 0));
                        Session::flash('ok', 'flash.vehicle_bought');
                    } else {
                        $id = $market->buyListing($p, (int) ($in['listing'] ?? 0));
                        Session::flash('ok', 'flash.vehicle_bought_used');
                    }
                    $back = $this->url('panel.vehicle', ['slug' => $id]);
                    break;
                case 'panel.fleet':
                case 'panel.vehicle':
                    $market = $this->market();
                    $vid = (int) ($in['vehicle'] ?? 0);
                    switch ($in['action'] ?? '') {
                        case 'sell_dealer':
                            $paid = $market->sellToDealer($p, $vid);
                            Session::flash('ok', 'flash.vehicle_sold_dealer', ['amount' => $this->i18n->money($paid)]);
                            $back = $this->url('panel.fleet');
                            break;
                        case 'list':
                            $market->listPrivate($p, $vid, self::cents((string) ($in['price'] ?? '')), (string) ($in['description'] ?? ''));
                            Session::flash('ok', 'flash.vehicle_listed');
                            break;
                        case 'withdraw':
                            $market->withdraw($p, (int) ($in['listing'] ?? 0));
                            Session::flash('ok', 'flash.vehicle_withdrawn');
                            break;
                        case 'install':
                            $market->installPart($p, $vid, (int) ($in['part'] ?? 0));
                            Session::flash('ok', 'flash.part_installed');
                            break;
                        default:
                            throw new NotFound();
                    }
                    break;
                case 'panel.licenses':
                    $action = (string) ($in['action'] ?? 'buy');
                    if (in_array($action, ['exam_pass', 'exam_fail'], true)) {
                        if (empty($this->cfg['alpha_simulation'])) {
                            throw new NotFound();
                        }
                        $exam = $this->licenses()->finishExam($p, $action === 'exam_pass');
                        Session::flash($action === 'exam_pass' ? 'ok' : 'error', $action === 'exam_pass' ? 'flash.exam_passed' : 'flash.exam_failed',
                            ['code' => $exam['license_code']]);
                    } else {
                        $code = (string) ($in['code'] ?? '');
                        $this->licenses()->buy($p, $code);
                        Session::flash('ok', in_array($code, Licenses::EXAM_LICENSES, true) ? 'flash.exam_started' : 'flash.license_bought');
                    }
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
                case 'panel.settings':
                    $acc = new Accounts($this->db(), self::avatarDir());
                    $uid = (int) $p['user_id'];
                    switch ($in['action'] ?? '') {
                        case 'avatar':
                            $acc->setAvatar($uid, $_FILES['avatar'] ?? []);
                            Session::flash('ok', 'flash.avatar_saved');
                            break;
                        case 'avatar_remove':
                            $acc->removeAvatar($uid);
                            Session::flash('ok', 'flash.saved');
                            break;
                        case 'password':
                            $acc->changePassword($uid, (string) ($in['current'] ?? ''), (string) ($in['new'] ?? ''), (string) ($in['repeat'] ?? ''));
                            Session::flash('ok', 'flash.password_saved');
                            break;
                        case 'delete':
                            $acc->delete($uid, (string) ($in['password'] ?? ''), !empty($in['confirm']));
                            Session::logout();
                            Session::flash('info', 'flash.account_deleted');
                            $this->redirect($this->url('home'));
                            return;
                        default:
                            $lang = in_array($in['locale'] ?? '', Routes::LANGS, true) ? $in['locale'] : 'es';
                            $acc->updateProfile($uid, (string) ($in['display_name'] ?? ''), (string) ($in['email'] ?? ''), $lang, (string) ($in['password'] ?? ''));
                            Session::flash('ok', 'flash.saved');
                            $back = Routes::path('panel.settings', $lang);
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

    /** Importe escrito por el jugador ("45.000", "45000,50", "45 000 €") a céntimos. */
    public static function cents(string $s): int
    {
        $s = preg_replace('/[^\d,.]/', '', $s) ?? '';
        if (preg_match('/^(.*)[,.](\d{1,2})$/', $s, $m)) {
            return (int) (preg_replace('/\D/', '', $m[1]) ?: '0') * 100 + (int) str_pad($m[2], 2, '0');
        }
        return (int) (preg_replace('/\D/', '', $s) ?: '0') * 100;
    }

    /** Máximo 10 intentos de entrar o registrarse por IP cada 15 minutos. */
    private function limitAttempts(): void
    {
        $ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|ets2e');
        $q = $this->db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip_hash = ? AND created_at > NOW() - INTERVAL 15 MINUTE');
        $q->execute([$ip]);
        if ((int) $q->fetchColumn() >= 10) {
            throw new GameError('err.too_many');
        }
        $this->db()->prepare('INSERT INTO login_attempts (ip_hash) VALUES (?)')->execute([$ip]);
        if (random_int(1, 50) === 1) {
            $this->db()->exec('DELETE FROM login_attempts WHERE created_at < NOW() - INTERVAL 1 DAY');
        }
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
    private function citySelect(): array
    {
        $en = $this->i18n->lang === 'en';
        $rows = $this->db()->query(
            'SELECT c.code, c.name, c.name_en, c.dlc, c.lat, c.lon, co.name AS country, co.name_en AS country_en
             FROM cities c JOIN countries co ON co.code = c.country_code'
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
            'vehicle' => $db->query("SELECT slug, CONCAT(brand, ' ', name) AS name, CONCAT(brand, ' ', name_en) AS name_en,
                                     kind AS `group`, kind AS group_en FROM vehicle_models ORDER BY kind = 'bus', kind, brand, sort")->fetchAll(),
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
