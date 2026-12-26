<?php
declare(strict_types=1);

// Prueba de punta a punta: php web/tests/smoke.php
// Aplica las migraciones en una base de datos VACÍA (la de config.php o, si no existe, la de config.example.php), da de alta a un
// jugador con camión y viajes, y abre todas las páginas y la API como lo harían el navegador y el programa.
require __DIR__ . '/../src/autoload.php';

use Ets2Economy\Db;
use Ets2Economy\Domain\Economy;
use Ets2Economy\Domain\GameError;
use Ets2Economy\Domain\JobBoard;
use Ets2Economy\Domain\Ledger;
use Ets2Economy\Domain\Lenders;
use Ets2Economy\Domain\Players;
use Ets2Economy\Domain\Rentals;
use Ets2Economy\Domain\Restart;
use Ets2Economy\Domain\VehicleMarket;
use Ets2Economy\Migrator;
use Ets2Economy\Web\Routes;

const HOST = '127.0.0.1:8097';
$file = __DIR__ . '/../config/config.php';
$cfg = require (is_file($file) ? $file : __DIR__ . '/../config/config.example.php');
$db = Db::connect($cfg['db']);
if ($db->query('SHOW TABLES')->fetchAll()) {
    fwrite(STDERR, "La base de datos no está vacía: esta prueba solo se pasa en una de pruebas recién creada\n");
    exit(1);
}

$failures = 0;
$tests = 0;
function check(bool $ok, string $what): void
{
    global $failures, $tests;
    $tests++;
    if (!$ok) {
        $failures++;
        echo "FALLO: {$what}\n";
    }
}

/** @return array{0:int, 1:string} estado y cuerpo. Las cookies se guardan de una petición a otra. */
function http(string $method, string $path, ?string $body = null, array $headers = []): array
{
    static $cookies = [];
    if ($cookies) {
        $headers[] = 'Cookie: ' . http_build_query($cookies, '', '; ');
    }
    $context = stream_context_create(['http' => ['method' => $method, 'content' => $body ?? '', 'header' => $headers, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30]]);
    $out = (string) @file_get_contents('http://' . HOST . $path, false, $context);
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $h, $m)) {
            $cookies[$m[1]] = $m[2];
        }
    }
    return [(int) (explode(' ', $http_response_header[0] ?? '')[1] ?? 0), $out];
}

// ------------------------------------------------------------------ Migraciones y datos

$migrator = new Migrator($db, __DIR__ . '/../migrations');
check(count($migrator->migrate()) === count(glob(__DIR__ . '/../migrations/*.sql')), 'migraciones: todas en una base de datos vacía');
check($migrator->migrate() === [], 'migraciones: la segunda vez no hace nada');

$email = 'prueba@example.com';
$password = 'Camiones-Verdes-77';
$players = new Players($db);
$new = $players->register($email, $password, 'Prueba', 'valencia', 100_000_000);
$one = static fn (string $sql): string => (string) $db->query($sql)->fetchColumn();
$market = new VehicleMarket($db, new Ledger($db));
$market->restock('valencia');
$market->buyNew($players->byUser($new['user_id']), (int) $one("SELECT c.id FROM vehicle_configs c JOIN vehicle_models m ON m.code = c.model_code
    WHERE m.kind = 'truck' AND m.sold_new = 1 AND m.dlc IS NULL ORDER BY c.price_cents LIMIT 1"), 'tow');
$truck = $one("SELECT id FROM vehicles WHERE owner_type = 'player'");
$plate = $one("SELECT plate FROM vehicles WHERE id = {$truck}");

// ------------------------------------------------------------------ Servidor

$log = tempnam(sys_get_temp_dir(), 'ets2e');
$public = __DIR__ . '/../public';
// Sin JIT: con Xdebug instalado, como en GitHub Actions, PHP avisa al arrancar de que no puede usarlo
$server = proc_open([PHP_BINARY, '-d', 'opcache.jit_buffer_size=0', '-d', "error_log={$log}", '-d', 'error_reporting=-1', '-S', HOST, '-t', $public, "{$public}/index.php"],
    [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
register_shutdown_function(static fn () => proc_terminate($server));
for ($i = 0; $i < 50 && http('GET', '/es/')[0] === 0; $i++) {
    usleep(100_000);
}

// ------------------------------------------------------------------ API, como el programa

[$status, $body] = http('POST', '/api/v1/client-tokens', (string) json_encode(['email' => $email, 'password' => $password, 'label' => 'Prueba']), ['Content-Type: application/json']);
$token = json_decode($body, true)['token'] ?? '';
check($status === 201 && $token !== '', "API: token ({$status} {$body})");
$auth = ["Authorization: Bearer {$token}", 'X-Client-Version: 999.0.0', 'Content-Type: application/json'];
$me = static fn (): array => (array) json_decode(http('GET', '/api/v1/me', null, $auth)[1], true);
$send = static fn (array ...$events): array => http('POST', '/api/v1/telemetry', (string) json_encode(['events' => $events]), $auth);
$event = static fn (string $type, int $time, array $data): array => ['type' => $type, 'game_time' => $time, 'data' => $data, 'uid' => "prueba-{$type}-{$time}"];
$job = ['cargo.id' => 'apples', 'cargo' => 'Manzanas', 'cargo.mass' => 20000, 'source.city.id' => 'valencia', 'destination.city.id' => 'madrid'];
$sample = static fn (int $time, int $km): array => $event('sample', $time, ['cargo' => 'apples', 'from' => 'valencia', 'to' => 'madrid', 'x' => -50000 + $km * 50, 'z' => 40000,
    'speed_kmh' => 80, 'odometer_km' => 1000 + $km, 'fuel_l' => 800 - $km / 3, 'truck' => 'Camión', 'truck_id' => 'x', 'truck_plate' => $plate, 'truck_wear' => [0, 0, 0, 0, $km / 10000], 'cargo_damage' => 0, 'paused' => false]);
$before = $me();
check(($before['own_truck'] ?? null) === true && is_bool($before['intro'] ?? null) && ($before['display_name'] ?? '') === 'Prueba', 'API: estado del jugador');
foreach ([[$event('job_started', 600, $job)], [$sample(601, 1)], [$sample(660, 100)], [$event('fine', 661, ['fine.offence' => 'speeding', 'fine.amount' => 100])]] as $batch) {
    [$status, $body] = $send(...$batch);
    check($status === 202, "API: {$batch[0]['type']} ({$status} {$body})");
}
check($one("SELECT ROUND(distance_km) FROM trips") === '99' && $one("SELECT truck_vehicle_id FROM trips") === $truck, 'viaje: kilómetros y camión');
check(count(json_decode(http('GET', '/api/v1/live/es')[1], true)['trucks'] ?? []) === 1, 'mapa en directo: sale el camión');
$delivered = $event('job_delivered', 700, $job + ['distance.km' => 350, 'delivery.time' => 100, 'revenue' => 1000, 'cargo.damage' => 0]);
$send($delivered);
$paid = $me();
check((int) $one('SELECT paid_cents FROM trips') > 0 && $paid['sync'] !== $before['sync'], 'entrega: se cobra y cambia la huella');
$send($delivered);
check($me()['state']['money'] === $paid['state']['money'], 'entrega: reenviarla no la paga dos veces');
[$status, $body] = http('POST', '/api/v1/profile/save', (string) file_get_contents(__DIR__ . '/fixtures/mini_game.sii.txt'), $auth);
check($status === 200 && str_contains($body, " money_account: {$paid['state']['money']}\n"), "partida: vuelve con el dinero de la web ({$status} " . substr($body, 0, 200) . ')');
check(http('GET', '/api/v1/me')[0] === 401, 'API: sin token no se entra');

// ------------------------------------------------------------------ Páginas, como el navegador

$slugs = ['city' => 'madrid', 'vehicle' => $one("SELECT slug FROM vehicle_models WHERE kind = 'truck' ORDER BY sort LIMIT 1"), 'listing' => $one("SELECT id FROM vehicle_listings WHERE status = 'active' LIMIT 1"),
    'market.brand' => 'volvo', 'market.dealer' => 'volvo-madrid', 'market.shop' => 'ocasion-valencia',
    'panel.vehicle' => $truck, 'panel.store.vehicle' => $truck, 'panel.trip' => $one('SELECT id FROM trips LIMIT 1'), 'lender' => 'pyra'];
$open = static function (bool $inside) use ($slugs): void {
    foreach (Routes::ALL as $route => $r) {
        // Fuera solo las públicas; las que piden un código o un préstamo que no hay, en ningún caso
        if ($inside !== str_starts_with($route, 'panel') || (str_contains($r['es'], '{slug}') && !isset($slugs[$route]))) {
            continue;
        }
        foreach (Routes::LANGS as $lang) {
            $path = Routes::path($route, $lang, ['slug' => $slugs[$route] ?? '']);
            [$status, $body] = http('GET', $path);
            check($status === 200 && str_contains($body, '</html>'), "página {$path}: {$status}");
            check(!$inside || str_contains($body, 'class="side"'), "página {$path}: lleva el menú lateral");
        }
    }
};
$open(false);
check(http('GET', '/es/panel')[0] === 303, 'panel: sin entrar lleva al acceso');
preg_match('/_csrf" value="(\w+)/', http('GET', '/es/entrar')[1], $m);
check(http('POST', '/es/entrar', http_build_query(['_csrf' => $m[1] ?? '', 'email' => $email, 'password' => $password]), ['Content-Type: application/x-www-form-urlencoded'])[0] === 303, 'entrar');
$open(true);
foreach (['companies', 'market', 'vehicles', 'cities'] as $route) {
    check(str_contains(http('GET', Routes::path($route, 'es'))[1], 'class="side"'), "página {$route}: con la sesión abierta lleva el menú lateral");
}

// ------------------------------------------------------------------ Tiendas: recoger en persona, grúa y viaje en vacío

$who = static fn (): array => $players->byUser($new['user_id']);
$post = static function (string $path, array $fields): int {
    preg_match('/_csrf" value="(\w+)/', http('GET', '/es/panel/viajar')[1], $m);
    return http('POST', $path, http_build_query(['_csrf' => $m[1] ?? ''] + $fields), ['Content-Type: application/x-www-form-urlencoded'])[0];
};
$db->exec("UPDATE players SET current_city = 'valencia', active_truck_id = {$truck}");
$db->exec("UPDATE vehicles SET garage_city = 'valencia' WHERE id = {$truck}");
$market->restock('madrid');
check((int) $one("SELECT COUNT(*) FROM vehicle_listings WHERE status = 'active' AND city_code = 'madrid' AND seller_type = 'system'") === VehicleMarket::SHOP_STOCK, 'tienda: se repone hasta su tope');
$used = $one("SELECT l.id FROM vehicle_listings l JOIN vehicles v ON v.id = l.vehicle_id LEFT JOIN vehicle_models m ON m.code = v.model_code
              WHERE l.status = 'active' AND l.city_code = 'madrid' ORDER BY v.kind = 'truck' LIMIT 1");
$usedVehicle = $one("SELECT vehicle_id FROM vehicle_listings WHERE id = {$used}");
$db->exec("INSERT IGNORE INTO player_dlcs (player_id, dlc) SELECT {$new['player_id']}, code FROM dlcs");
$db->exec("INSERT IGNORE INTO player_dlcs (player_id, dlc) SELECT {$new['player_id']}, dlc FROM vehicle_models WHERE dlc IS NOT NULL");
$db->exec("INSERT INTO garages (city_code, owner_player_id, places, price_cents) VALUES ('valencia', {$new['player_id']}, 5, 0)");
$post('/es/mercado/segunda-mano/ocasion-madrid', ['action' => 'buy_listing', 'listing' => $used]);
check($one("SELECT owner_type FROM vehicles WHERE id = {$usedVehicle}") === 'dealer', 'tienda: desde otra ciudad y sin grúa no se compra');
$cash = (int) $who()['cash_cents'];
$price = (int) $one("SELECT price_cents FROM vehicle_listings WHERE id = {$used}");
$post('/es/mercado/segunda-mano/ocasion-madrid', ['action' => 'buy_listing', 'listing' => $used, 'delivery' => 'tow']);
$towed = $cash - (int) $who()['cash_cents'] - $price;
check($one("SELECT garage_city FROM vehicles WHERE id = {$usedVehicle} AND owner_type = 'player'") === 'valencia' && $towed > 100000 && $towed < 250000, "tienda: la grúa lo trae y se cobra aparte ({$towed})");
$post('/es/panel/viajar', ['to' => 'madrid', 'mode' => 'train', 'back' => '/es/mercado/segunda-mano/ocasion-madrid']);
check($who()['current_city'] === 'madrid' && $who()['active_truck_id'] === null, 'viajar en tren: el camión se queda');
$post('/es/panel/flota', ['action' => 'drive', 'vehicle' => $truck]);
check($who()['active_truck_id'] === null, 'flota: no se conduce un camión que está en otra ciudad');
check(str_contains(http('GET', '/es/mercado/segunda-mano/ocasion-madrid')[1], 'Estás en Madrid'), 'tienda: reconoce que estás en ella');
$post('/es/panel/flota', ['action' => 'tow', 'vehicle' => $truck]);
$post('/es/panel/flota', ['action' => 'drive', 'vehicle' => $truck]);
check((int) $who()['active_truck_id'] === (int) $truck, 'flota: en grúa vuelve a estar a mano');
$post('/es/panel/viajar', ['to' => 'valencia', 'mode' => 'truck']);
check($who()['current_city'] === 'madrid' && ($me()['empty_trip']['to'] ?? null) === 'Valencia', 'viaje en vacío: el programa sabe adónde va');
$valencia = $db->query("SELECT lat, lon FROM cities WHERE code = 'valencia'")->fetch();
$goal = Ets2Economy\Domain\MapProjection::point((float) $valencia['lat'], (float) $valencia['lon']);
$best = [INF, 0, 0];
for ($x = -100000; $x < 0; $x += 500) {
    for ($z = 0; $z < 80000; $z += 500) {
        $p = Ets2Economy\Domain\MapProjection::fromGame((float) $x, (float) $z);
        $best = min($best, [hypot($p[0] - $goal[0], $p[1] - $goal[1]), $x, $z]);
    }
}
$empty = static fn (int $time, int $x, int $z): array => $event('sample', $time, ['x' => $x, 'z' => $z, 'odometer_km' => 5000, 'truck_plate' => $plate, 'truck_wear' => [0, 0, 0, 0, 0], 'paused' => false]);
$send($empty(710, $best[1], $best[2] - 20000));
check($who()['current_city'] === 'madrid', 'viaje en vacío: a mitad de camino no ha llegado');
$cash = (int) $who()['cash_cents'];
$send($empty(720, $best[1], $best[2]));
$send($empty(721, $best[1], $best[2]));
$fuel = $cash - (int) $who()['cash_cents'];
check($who()['current_city'] === 'valencia' && $me()['empty_trip'] === null && $fuel > 14000 && $fuel < 20000
    && $one("SELECT garage_city FROM vehicles WHERE id = {$truck}") === 'valencia', "viaje en vacío: al llegar se paga el gasóleo una vez ({$fuel})");
check(str_contains(http('GET', '/es/panel/economia')[1], 'Gasóleo en vacío'), 'economía: apunte del viaje en vacío');

// ------------------------------------------------------------------ Un trabajo de la bolsa: solo se cobra conduciéndolo

$board = new JobBoard($db, new Ledger($db));
$player = static fn (): array => $players->byUser($new['user_id']);
$licenses = $players->licenses($new['player_id']);
$offer = current(array_filter($board->offersIn($player()['current_city']), static fn (array $o): bool => in_array($o['required_license'], $licenses, true)));
$board->accept($player(), (int) ($offer['id'] ?? 0));
$accepted = $board->active($new['player_id']);
$now = $me();
check($now['intro'] === false && [$now['job']['cargo_id'], $now['job']['from_id'], $now['job']['to_id']] === [$accepted['cargo'], $accepted['from_game'], $accepted['to_game']], 'API: el trabajo que se puede conducir');
preg_match('/_csrf" value="(\w+)/', http('GET', '/es/panel/trabajos')[1], $m);
http('POST', '/es/panel/trabajos', http_build_query(['_csrf' => $m[1] ?? '', 'action' => 'simulate']), ['Content-Type: application/x-www-form-urlencoded']);
check($board->active($new['player_id']) !== null, 'bolsa: no se puede entregar desde la web');
$job = ['cargo.id' => $accepted['cargo'], 'source.city.id' => $accepted['from_game'], 'destination.city.id' => $accepted['to_game']];
[$status, $body] = $send($event('job_started', 800, $job), $event('job_delivered', 1200, $job + ['distance.km' => (float) $accepted['distance_km'], 'delivery.time' => 400, 'cargo.damage' => 0]));
check($status === 202 && $board->active($new['player_id']) === null && (int) $one("SELECT paid_cents FROM jobs WHERE id = {$accepted['id']}") > 0, "bolsa: conducido en ETS2, se cobra ({$status} {$body})");

// ------------------------------------------------------------------ Financieras: firmar, pagar, deber, devolver y perder el vehículo

$tenant = $players->register('inquilino@example.com', $password, 'Inquilino', 'valencia', 500_000);
$renter = static fn (): array => $players->byUser($tenant['user_id']);
$ledger = new Ledger($db);
$cash = $ledger->account('player', $tenant['player_id'], 'cash');
$clock = static fn (int $months) => $db->exec("UPDATE players SET game_time_min = game_time_min + {$months} * " . Economy::MONTH_MIN . " WHERE id = {$tenant['player_id']}");
$money = static fn (int $cents) => $ledger->post('Prueba', [$cash => $cents, $ledger->account('system', null, 'grants') => -$cents], 'test');
$lease = static fn (int $vehicle): array => $db->query("SELECT * FROM rentals WHERE asset = 'vehicle' AND asset_id = {$vehicle} ORDER BY id DESC LIMIT 1")->fetch();
$refused = static function (callable $do): string {
    try {
        $do();
        return '';
    } catch (GameError $e) {
        return $e->getMessage();
    }
};
$db->exec("UPDATE players SET current_city = 'madrid' WHERE id = {$tenant['player_id']}"); // hay concesionario de remolques
$balanced = static fn (): bool => $one('SELECT COALESCE(SUM(amount_cents), 0) FROM ledger_postings') === '0';
$config = (int) $one("SELECT c.id FROM vehicle_configs c JOIN vehicle_models m ON m.code = c.model_code WHERE m.kind = 'trailer' AND m.sold_new = 1 AND m.dlc IS NULL AND c.dlc IS NULL ORDER BY c.price_cents LIMIT 1");
$price = (int) $one("SELECT price_cents FROM vehicle_configs WHERE id = {$config}");
check($refused(fn () => $market->rentNew($renter(), $config, 'hansekontor')) === 'err.lender_denied', 'financieras: la exigente rechaza a un novato');
check($refused(fn () => $market->rentNew($renter(), $config, 'ninguna')) === 'err.lender_unknown', 'financieras: hay que elegir una que exista');

// Con fianza y permanencia: paga el mes con kilómetros de más, no puede devolverlo sin dinero y recupera la fianza al cumplir
$db->exec("UPDATE players SET deliveries = 50, reputation = 50 WHERE id = {$tenant['player_id']}");
$money(5_000_000);
$offer = Lenders::offer('navigli', $price);
$before = $ledger->balance($cash);
$van = $market->rentNew($renter(), $config, 'navigli');
check($ledger->balance($cash) === $before - $offer['today'] && (int) $lease($van)['deposit_cents'] === 2 * $offer['rent'], 'financieras: al firmar se cobran el mes y la fianza');
$rentals = static fn (): Rentals => new Rentals($db, new Ledger($db));
$db->exec("UPDATE vehicles SET odometer_km = odometer_km + 9000 WHERE id = {$van}");
$clock(1);
$before = $ledger->balance($cash);
$rentals()->settle($tenant['player_id']);
check($ledger->balance($cash) === $before - $offer['rent'] - 1000 * 8, 'financieras: mes siguiente con 1.000 km de más');
$rentals()->settle($tenant['player_id']);
check($ledger->balance($cash) === $before - $offer['rent'] - 1000 * 8, 'financieras: el mes no se cobra dos veces');
$before = $ledger->balance($cash);
$rentals()->giveBack($renter(), (int) $lease($van)['id']);
check($ledger->balance($cash) === $before + 2 * $offer['rent'] - intdiv(4 * $offer['rent'] * 40, 100), 'financieras: devolver antes descuenta la permanencia de la fianza');
check($one("SELECT renter_player_id IS NULL FROM vehicles WHERE id = {$van}") === '1' && $one("SELECT COUNT(*) FROM vehicle_listings WHERE vehicle_id = {$van} AND status = 'active'") === '1',
    'financieras: al devolverlo sale a la venta como usado');

// Sin dinero: recargo, pago con retraso, y a los dos meses se lo llevan y queda deuda
$offer = Lenders::offer('cierzo', $price);
$van = $market->rentNew($renter(), $config, 'cierzo');
$money(-$ledger->balance($cash));
$clock(1);
$rentals()->settle($tenant['player_id']);
$owed = (int) round($offer['rent'] * 1.1);
check((int) $lease($van)['debt_cents'] === $owed && $lease($van)['status'] === 'active', 'financieras: un mes sin pagar deja deuda con recargo');
$money($owed);
$rentals()->settle($tenant['player_id']);
check($ledger->balance($cash) === 0 && (int) $lease($van)['debt_cents'] === 0 && (int) $lease($van)['missed'] === 0, 'financieras: la deuda se cobra al haber dinero');
$clock(2);
$events = $rentals();
$events->settle($tenant['player_id']);
$end = $lease($van);
check($events->events === ['missed' => 2, 'withdrawn' => 1] && $end['status'] === 'unpaid' && (int) $end['debt_cents'] === (int) round(($owed + $offer['rent']) * 1.1), 'financieras: a los dos meses se lo llevan');
$facts = (new Lenders($db, $ledger))->facts($renter());
check($facts['debt'] > 0 && !$facts['clean'], 'financieras: el impago consta y bloquea otros alquileres');
$money($facts['debt']);
$rentals()->settle($tenant['player_id']);
check($ledger->balance($cash) === 0 && (new Lenders($db, $ledger))->facts($renter())['debt'] === 0, 'financieras: la deuda de un contrato acabado se paga sola');
check($balanced(), 'financieras: el libro cuadra');

// Reiniciar la cuenta no devuelve fianzas ni arrastra deudas
$money(5_000_000);
$db->exec("UPDATE rentals SET ended_game_min = NULL WHERE renter_player_id = {$tenant['player_id']}");
$market->rentNew($renter(), $config, 'navigli');
(new Restart($db, new Ledger($db)))->run($tenant['player_id'], 'valencia', 500_000);
check((new Ledger($db))->balance((new Ledger($db))->account('player', $tenant['player_id'], 'cash')) === 500_000 && (new Ledger($db))->balance($ledger->account('system', null, 'lease_deposits')) === 0,
    'financieras: al empezar de cero se pierde la fianza');
check($balanced(), 'financieras: el libro cuadra tras reiniciar');

// Desde la web
$config = $one("SELECT c.id FROM vehicle_configs c JOIN vehicle_models m ON m.code = c.model_code WHERE m.kind = 'trailer' AND m.sold_new = 1 AND m.dlc IS NULL AND c.dlc IS NULL ORDER BY c.price_cents LIMIT 1");
$used = $one("SELECT id FROM vehicle_listings WHERE seller_type = 'system' AND status = 'active' LIMIT 1");
foreach (['/es/panel/alquilar?config=' . $config, '/en/dashboard/rent?listing=' . $used] as $path) {
    [$status, $body] = http('GET', $path);
    check($status === 200 && substr_count($body, 'firm__name') >= 5, "financieras: ofertas en {$path} ({$status})");
}
check(http('GET', '/es/panel/alquilar?listing=999999')[0] === 404 && http('GET', '/es/financieras/ninguna')[0] === 404, 'financieras: 404 si no existe');
preg_match('/_csrf" value="(\w+)/', http('GET', '/es/panel/alquilar')[1], $m);
http('POST', '/es/panel/alquilar', http_build_query(['_csrf' => $m[1] ?? '', 'config' => $config, 'lender' => 'cierzo', 'delivery' => 'tow']), ['Content-Type: application/x-www-form-urlencoded']);
check($one("SELECT COUNT(*) FROM rentals WHERE renter_player_id = {$new['player_id']} AND lender = 'cierzo' AND status = 'active'") === '1', 'financieras: se firma desde la web');
check(str_contains(http('GET', '/es/panel/flota')[1], 'Cierzo Renting') && str_contains(http('GET', '/es/panel/alquilar')[1], 'Cierzo Renting'), 'financieras: el contrato sale en la flota');

$errors = trim((string) file_get_contents($log));
check($errors === '', "avisos y errores de PHP:\n{$errors}");
echo $failures ? "{$failures} de {$tests} comprobaciones fallan\n" : "{$tests}/{$tests} comprobaciones OK\n";
exit($failures ? 1 : 0);
