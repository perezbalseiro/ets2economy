<?php
declare(strict_types=1);

// Prueba de punta a punta: php web/tests/smoke.php
// Aplica las migraciones en una base de datos VACÍA (la de config.php o, si no existe, la de config.example.php), da de alta a un
// jugador con camión y viajes, y abre todas las páginas y la API como lo harían el navegador y el programa.
require __DIR__ . '/../src/autoload.php';

use Ets2Economy\Db;
use Ets2Economy\Domain\Companies;
use Ets2Economy\Domain\GameError;
use Ets2Economy\Domain\JobBoard;
use Ets2Economy\Domain\Ledger;
use Ets2Economy\Domain\Players;
use Ets2Economy\Domain\Restart;
use Ets2Economy\Domain\VehicleMarket;
use Ets2Economy\Domain\Wallets;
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
$market->restockDealer();
$market->buyNew($players->byUser($new['user_id']), (int) $one("SELECT c.id FROM vehicle_configs c JOIN vehicle_models m ON m.code = c.model_code
    WHERE m.kind = 'truck' AND m.sold_new = 1 AND m.dlc IS NULL ORDER BY c.price_cents LIMIT 1"));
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
    'panel.vehicle' => $truck, 'panel.store.vehicle' => $truck, 'panel.trip' => $one('SELECT id FROM trips LIMIT 1')];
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

// ------------------------------------------------------------------ Cuentas: la personal y la de la empresa

$wallets = new Wallets($db, new Ledger($db));
$fails = static function (callable $do): ?string {
    try {
        $do();
    } catch (GameError $e) {
        return $e->getMessage();
    }
    return null;
};
$balances = static fn (): array => array_column($wallets->all($new['player_id']), 'balance', 'scope');
$cash = $balances()['personal'];
check($player()['company_cash_cents'] === null, 'cabecera: sin empresa no hay segundo saldo');
check(array_keys($balances()) === ['personal'] && $wallets->business($new['player_id'])['scope'] === 'personal', 'cuentas: sin empresa, solo la personal');
check($fails(static fn () => $wallets->transfer($new['player_id'], 'personal', 'company', 100)) === 'err.no_company', 'cuentas: sin empresa no hay traspasos');
$companies = new Companies($db, new Ledger($db));
$create = static fn (string $name, int $capital = 1_000_000, int $driver = 40): ?string => $fails(static fn () => $companies->create($player(), $name, 'valencia', $capital, $driver, 25));
check($create('<b>') === 'err.company_name' && $create('Prueba', 100) === 'err.company_capital' && $create('Prueba', 1_000_000, 101) === 'err.company_share' && $create('Prueba', $cash) === 'err.company_money', 'empresa: datos no válidos');
preg_match('/_csrf" value="(\w+)/', http('GET', '/es/panel/empresa')[1], $m);
http('POST', '/es/panel/empresa', http_build_query(['_csrf' => $m[1] ?? '', 'action' => 'create', 'name' => 'Transportes Peña & Hijos', 'city' => 'valencia', 'capital' => '10.000', 'driver_share' => '40', 'profit_share' => '25']), ['Content-Type: application/x-www-form-urlencoded']);
check(($wallets->company($new['player_id'])['slug'] ?? '') === 'transportes-pena-hijos' && $create('Otra') === 'err.company_exists', 'empresa: alta desde la web, una por jugador');
$cash -= Companies::FEE_CENTS + 1_000_000;
check($balances() === ['personal' => $cash, 'company' => 1_000_000] && $wallets->business($new['player_id'])['scope'] === 'company', 'empresa: el capital pasa a su cuenta');
$wallets->transfer($new['player_id'], 'personal', 'company', 250_000);
check($balances() === ['personal' => $cash - 250_000, 'company' => 1_250_000], 'cuentas: traspaso a la empresa');
check($fails(static fn () => $wallets->transfer($new['player_id'], 'company', 'personal', 1_250_001)) === 'err.transfer_funds', 'cuentas: no se traspasa más de lo que hay');
check($fails(static fn () => $wallets->transfer($new['player_id'], 'company', 'personal', -5)) === 'err.transfer_amount', 'cuentas: el importe es positivo');
check($fails(static fn () => $wallets->transfer($new['player_id'], 'company', 'company', 5)) === 'err.transfer_same', 'cuentas: hacen falta dos distintas');

// Un porte para la empresa: cobra ella, paga los gastos y reparte
$cash -= 250_000;
$offer = current(array_filter($board->offersIn($player()['current_city']), static fn (array $o): bool => in_array($o['required_license'], $licenses, true)));
$board->accept($player(), (int) $offer['id']);
$accepted = $board->active($new['player_id']);
$job = ['cargo.id' => $accepted['cargo'], 'source.city.id' => $accepted['from_game'], 'destination.city.id' => $accepted['to_game']];
$send($event('job_started', 2000, $job), $event('job_delivered', 2400, $job + ['distance.km' => (float) $accepted['distance_km'], 'delivery.time' => 400, 'cargo.damage' => 0]));
$t = $db->query("SELECT * FROM trips WHERE job_id = {$accepted['id']}")->fetch();
$profit = $t['paid_cents'] - $t['fuel_cents'] - $t['toll_cents'];
check($profit > 0 && $t['fuel_cents'] > 0 && (int) $t['wage_cents'] === intdiv($profit * 40, 100), 'empresa: el conductor cobra su parte del beneficio');
$now = ['personal' => $cash + $t['wage_cents'], 'company' => 1_250_000 + $profit - $t['wage_cents']];
check($balances() === $now, 'empresa: el resto se queda en su cuenta');
check([(int) $player()['cash_cents'], (int) $player()['company_cash_cents']] === array_values($now), 'empresa: saldos de la cabecera');
check($companies->closeMonths($new['player_id']) === null, 'empresa: antes de acabar el mes no hay paga de beneficios');
$db->prepare('UPDATE players SET game_time_min = game_time_min + 10080 WHERE id = ?')->execute([$new['player_id']]);
$db->prepare('UPDATE insurance_policies SET auto_renew = 0 WHERE player_id = ?')->execute([$new['player_id']]);
[$status, $body] = http('GET', '/es/panel/empresa');
$paid = intdiv(($profit - $t['wage_cents']) * 25, 100);
check($status === 200 && str_contains($body, 'Transportes Peña &amp; Hijos'), "empresa: página del panel ({$status})");
check($balances() === ['personal' => $now['personal'] + $paid, 'company' => $now['company'] - $paid], 'empresa: al cerrar el mes el dueño cobra su parte');
check($companies->closeMonths($new['player_id']) === null && count($companies->months((int) $wallets->company($new['player_id'])['id'])) === 1, 'empresa: el mes se cierra una vez');
foreach (['/en/dashboard/company', '/es/empresas', '/es/empresas/transportes-pena-hijos', '/es/panel/trabajos', '/es/panel/economia', '/es/panel/taller', '/es/panel/seguros', "/es/panel/viajes/{$t['id']}", '/es/ciudades/valencia'] as $path) {
    check(http('GET', $path)[0] === 200, "empresa: {$path}");
}
if (getenv('KEEP')) {
    exit; // para mirar la web con estos datos
}
(new Restart($db, new Ledger($db)))->run($new['player_id'], 'madrid', 500_000);
check($balances() === ['personal' => 500_000], 'cuentas: al reiniciar se cierra la empresa y queda el saldo inicial');
check($one('SELECT COALESCE(SUM(amount_cents), 0) FROM ledger_postings') === '0', 'libro contable: cuadrado');

$errors = trim((string) file_get_contents($log));
check($errors === '', "avisos y errores de PHP:\n{$errors}");
echo $failures ? "{$failures} de {$tests} comprobaciones fallan\n" : "{$tests}/{$tests} comprobaciones OK\n";
exit($failures ? 1 : 0);
