<?php
declare(strict_types=1);

// Tests sin dependencias: php web/tests/run.php
require __DIR__ . '/../src/autoload.php';

use Ets2Economy\Domain\MapProjection;
use Ets2Economy\Domain\RoadMap;
use Ets2Economy\Game\OwnedGarages;
use Ets2Economy\Game\OwnedVehicles;
use Ets2Economy\Game\SaveState;
use Ets2Economy\Game\TrailerParts;
use Ets2Economy\Game\TruckParts;
use Ets2Economy\Domain\IntroJob;
use Ets2Economy\Sii\BsiiDecoder;
use Ets2Economy\Sii\SiiCrypto;
use Ets2Economy\Sii\SiiDocument;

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

/** Construye un BSII v3 mínimo con una estructura y una unidad. */
function miniBsii(): string
{
    $str = static fn (string $s) => pack('V', strlen($s)) . $s;
    $token = static function (string $s): string {
        $chars = '0123456789abcdefghijklmnopqrstuvwxyz_';
        $v = 0;
        for ($i = strlen($s) - 1; $i >= 0; $i--) {
            $v = $v * 38 + strpos($chars, $s[$i]) + 1;
        }
        return pack('P', $v);
    };
    $b = 'BSII' . pack('V', 3);
    // estructura 1 "bank": money_account (int64 0x31), loan_limit (uint32 0x27), app_enabled (bool 0x35),
    // name (string 0x01), city (token 0x03), rates (array float 0x06)
    $b .= pack('V', 0) . chr(1) . pack('V', 1) . $str('bank');
    foreach ([[0x31, 'money_account'], [0x27, 'loan_limit'], [0x35, 'app_enabled'], [0x01, 'name'], [0x03, 'city'], [0x06, 'rates']] as [$t, $n]) {
        $b .= pack('V', $t) . $str($n);
    }
    $b .= pack('V', 0);
    // unidad con id nombrado "garage.madrid"
    $b .= pack('V', 1) . chr(2) . $token('garage') . $token('madrid');
    $b .= pack('q', -2500) . pack('V', 500000) . chr(1) . $str('Grupo "Test"') . $token('valencia');
    $b .= pack('V', 2) . pack('g', 1.0) . pack('g', 0.1);
    // unidad con id sin nombre
    $b .= pack('V', 1) . chr(0xFF) . pack('P', 0x194b7bcf0a8);
    $b .= pack('q', 7) . pack('V', 1) . chr(0) . $str('') . pack('P', 0) . pack('V', 0);
    $b .= pack('V', 0) . chr(0); // fin
    return $b;
}

// 1. Cifrado: ida y vuelta
$plain = "SiiNunit\n{\n}\n";
$enc = SiiCrypto::encrypt($plain);
check(SiiCrypto::isEncrypted($enc), 'encrypt genera cabecera ScsC');
check(SiiCrypto::decrypt($enc) === $plain, 'decrypt(encrypt(x)) === x');
check(SiiCrypto::decrypt($plain) === $plain, 'decrypt deja intacto un fichero sin cifrar');

// 2. BSII a texto
$text = (new BsiiDecoder())->toText(miniBsii());
check(str_contains($text, 'bank : garage.madrid {'), 'id nombrado');
check(str_contains($text, ' money_account: -2500'), 'int64 negativo');
check(str_contains($text, ' loan_limit: 500000'), 'uint32');
check(str_contains($text, ' app_enabled: true'), 'bool');
check(str_contains($text, ' name: "Grupo \\"Test\\""'), 'cadena con comillas escapadas');
check(str_contains($text, ' city: valencia'), 'token base 38');
check(str_contains($text, " rates: 2\n rates[0]: 1\n rates[1]: &3dcccccd"), 'array de floats (exacto y hex)');
check(str_contains($text, 'bank : _nameless.194.b7bc.f0a8 {'), 'id sin nombre con formato del juego');
check(str_contains($text, ' city: ""'), 'token vacío');

// Valores vacíos, giros y posiciones: con otra escritura ETS2 no abre la partida («Se ha producido un error con la partida guardada»)
$b = 'BSII' . pack('V', 3) . pack('V', 0) . chr(1) . pack('V', 1) . pack('V', 1) . 'v';
foreach ([[0x27, 'u32'], [0x2B, 'u16'], [0x29, 's16'], [0x33, 'u64'], [0x33, 'grande'], [0x2B, 'cero'], [0x18, 'giros'], [0x19, 'norte'], [0x19, 'sur']] as [$t, $n]) {
    $b .= pack('V', $t) . pack('V', strlen($n)) . $n;
}
$place = static fn (int $x, int $z): string => pack('g8', 100.5, 20, 30, ($x + 2048) | (($z + 2048) << 12), 1, 0, 0, 0);
$b .= pack('V', 0) . pack('V', 1) . chr(0xFF) . pack('P', 1) . pack('V', 0xFFFFFFFF) . pack('v', 0xFFFF) . pack('v', 0x7FFF) . pack('P', -1) . pack('P', -4523424674107501705) . pack('v', 0)
    . pack('V', 1) . pack('g4', 1, 0, 0, 0) . $place(-10, -3) . $place(2, 5) . pack('V', 0) . chr(0);
$v = SiiDocument::fromAny($b);
foreach (['u32', 'u16', 's16', 'u64'] as $k) {
    check($v->get('_nameless.1', $k) === 'nil', "valor vacío {$k}");
}
check($v->get('_nameless.1', 'cero') === '0' && $v->get('_nameless.1', 'giros') === ['(1; 0, 0, 0)'], 'giro con punto y coma');
check($v->get('_nameless.1', 'grande') === '13923319399602049911', 'entero de 64 bits sin signo: ' . $v->get('_nameless.1', 'grande'));
$hex = static fn (float $f): string => '&' . bin2hex(strrev(pack('g', $f)));
check($v->get('_nameless.1', 'norte') === '(' . $hex(100.5 - 5120) . ', 20, -1506) (1; 0, 0, 0)', 'posición al norte del origen: ' . $v->get('_nameless.1', 'norte'));
check($v->get('_nameless.1', 'sur') === '(' . $hex(100.5 + 1024) . ', 20, 2590) (1; 0, 0, 0)', 'posición al sur del origen');
check(SiiDocument::parse($v->toText())->toText() === $v->toText(), 'valores vacíos y giros: ida y vuelta');
$old = SiiDocument::parse("SiiNunit\n{\nv : a {\n t: 4294967295\n urgency: 65535\n company_check_hash: -4523424674107501705\n m: 65535\n g: 1\n g[0]: (1, &3f000000, 0, 0)\n p: (1, 2, 3)\n q: (1, 2, 3) (1; 0, 0, 0)\n s: \"(1, 2, 3, 4)\"\n}\n}\n");
check([$old->get('a', 't'), $old->get('a', 'urgency'), $old->get('a', 'company_check_hash'), $old->get('a', 'm'), $old->get('a', 'g'), $old->get('a', 'p'), $old->get('a', 'q'), $old->get('a', 's')]
    === ['nil', 'nil', '13923319399602049911', '65535', ['(1; &3f000000, 0, 0)'], '(1, 2, 3)', '(1, 2, 3) (1; 0, 0, 0)', '"(1, 2, 3, 4)"'], 'repara las partidas que preparó la web antes');

// Trabajo de introducción: tarifa de la bolsa con camión de empresa
check(IntroJob::pay(300, 133, 0.0) === 17955 && IntroJob::pay(20, 133, 0.0) === 5400 && IntroJob::pay(300, 133, 0.1) === 16160 && IntroJob::pay(300, null, 2.0) === 0, 'introducción: pago');

// 3. Documento de texto: ida y vuelta y cifrado + binario
$fixture = (string) file_get_contents(__DIR__ . '/fixtures/mini_game.sii.txt');
$doc = SiiDocument::parse($fixture);
check(SiiDocument::parse($doc->toText())->toText() === $doc->toText(), 'texto estable tras dos pasadas');
check(SiiDocument::fromAny(SiiCrypto::encrypt(miniBsii()))->get('garage.madrid', 'loan_limit') === '500000', 'fromAny: cifrado + binario');

// 4. Estado del guardado
$state = new SaveState($doc);
$s = $state->summary();
check($s['money'] === 1500, 'resumen: dinero');
check($s['hq_city'] === 'valencia', 'resumen: sede');
check($s['garages'] === [['city' => 'valencia', 'status' => 6]], 'resumen: solo garajes en propiedad');
$state->applyServerState(['money' => 0, 'skills' => ['adr' => 99, 'heavy' => 2], 'hq_city' => 'madrid']);
$s = (new SaveState(SiiDocument::parse($doc->toText())))->summary();
check($s['money'] === 0, 'aplicar: dinero');
check($s['skills']['adr'] === 63, 'aplicar: ADR limitado a 63');
check($s['skills']['heavy'] === 2, 'aplicar: habilidad');
check($s['hq_city'] === 'madrid', 'aplicar: sede');
$locks = static function (string $list, string $trucks): array {
    $d = SiiDocument::parse("SiiNunit\n{\neconomy : .e {\n{$list}}\nplayer : .p {\n{$trucks}}\n}\n");
    (new SaveState($d))->lockScreens();
    return (array) SiiDocument::parse($d->toText())->get('.e', 'screen_access_list');
};
$locked = $locks(" screen_access_list: 2\n screen_access_list[0]: \"jobs.company\"\n screen_access_list[1]: \"screen.bank\"\n", " trucks: 0\n");
check($locked[0] === '"jobs.company"' && count($locked) === count(SaveState::LOCKED_SCREENS) + 1 && in_array('"truck.dealer"', $locked, true), 'pantallas: cierra las de gestión sin repetir y respeta lo que ya cerraba el juego');
check(!in_array('"jobs.company"', $locks(" screen_access_list: 1\n screen_access_list[0]: \"jobs.company\"\n", " trucks: 1\n trucks[0]: a\n"), true), 'pantallas: con camión propio, abre el Mercado de transportes');
check(array_intersect($locks(" screen_access_list: 0\n", " trucks: 0\n"), ['"jobs.quick"', '"jobs.company"', '"screen.map"', '"truck.service"']) === [], 'pantallas: no cierra las que hacen falta para conducir');
try {
    $state->applyServerState(['hq_city' => 'x"; inject']);
    check(false, 'rechaza ciudad no válida');
} catch (InvalidArgumentException) {
    check(true, 'rechaza ciudad no válida');
}

// 5. Migraciones: división de sentencias
$st = \Ets2Economy\Migrator::statements("-- comentario\nCREATE TABLE a (x INT);\n\nINSERT INTO a VALUES (1), (2);\n");
check($st === ['CREATE TABLE a (x INT)', 'INSERT INTO a VALUES (1), (2)'], 'migraciones: separa sentencias y quita comentarios');
$all = glob(__DIR__ . '/../migrations/*.sql');
check(count($all) >= 2, 'migraciones: existen los ficheros');
foreach ($all as $f) {
    check(preg_match('/^\d{4}_[a-z0-9_]+\.sql$/', basename($f)) === 1, 'migraciones: nombre válido ' . basename($f));
}


// 6. Web: rutas en los dos idiomas
use Ets2Economy\Web\BankPages;
use Ets2Economy\Web\I18n;
use Ets2Economy\Web\Routes;
use Ets2Economy\Domain\Geo;
use Ets2Economy\Domain\JobBoard;
use Ets2Economy\Domain\Travel;

foreach (Routes::ALL as $name => $r) {
    foreach (Routes::LANGS as $lang) {
        $params = str_contains($r[$lang], '{slug}') ? ['slug' => 'a-coruna'] : [];
        $path = Routes::path($name, $lang, $params);
        $m = Routes::match($lang, substr($path, strlen($lang) + 2));
        check($m !== null && $m[0] === $name && $m[1] === $params, "rutas: {$name} ({$lang}) ida y vuelta");
    }
}
check(Routes::match('es', 'ciudades/../panel') === null, 'rutas: rechaza slugs raros');
// Menú del panel: todas las rutas existen, llevan icono y las direcciones antiguas redirigen a rutas vigentes
foreach (array_keys(Routes::PANEL_MENU) as $name) {
    check(isset(Routes::ALL[$name]), "menú: la ruta {$name} existe");
    check(isset(\Ets2Economy\Web\View::ICONS[$name]), "menú: {$name} tiene icono");
}
foreach (Routes::MOVED as $lang => $moved) {
    foreach ($moved as $old => $name) {
        check(isset(Routes::ALL[$name]) && Routes::match($lang, $old) === null, "rutas: {$old} ({$lang}) redirige a {$name}");
    }
}
check(Routes::match('en', 'ciudades') === null, 'rutas: la URL española no vale en inglés');

// 7. Traducciones: mismas claves en es y en, y toda clave fija usada en plantillas existe
$es = I18n::load('es');
$en = I18n::load('en');
// Mapa web: toda ruta (salvo las acciones solo POST) tiene sección y nombre visible en los dos idiomas
foreach (Routes::ALL as $name => $r) {
    if ($name === 'logout') {
        continue;
    }
    check(in_array($r['cat'] ?? null, Routes::CATEGORIES, true), "mapa web: la ruta {$name} tiene 'cat' válida");
    foreach (['es' => $es, 'en' => $en] as $lang => $dict) {
        check(isset($dict['sitemap.route.' . $name]), "mapa web: falta sitemap.route.{$name} en {$lang}");
        check(!isset($r['cat']) || isset($dict['sitemap.cat.' . $r['cat']]), "mapa web: falta sitemap.cat.{$r['cat']} en {$lang}");
    }
}
check(array_diff_key($es, $en) === [], 'i18n: claves de es que faltan en en: ' . implode(', ', array_keys(array_diff_key($es, $en))));
check(array_diff_key($en, $es) === [], 'i18n: claves de en que faltan en es: ' . implode(', ', array_keys(array_diff_key($en, $es))));
$files = array_merge(glob(__DIR__ . '/../templates/*.php'), glob(__DIR__ . '/../templates/*/*.php'), glob(__DIR__ . '/../templates/*/*/*.php'),
    glob(__DIR__ . '/../src/*/*.php'));
foreach ($files as $f) {
    preg_match_all("/(?:->te?|GameError|flash)\\((?:'[a-z]+', )?'([a-z0-9_]+\\.[a-z0-9_.]*[a-z0-9_])'\\s*[,)]/", (string) file_get_contents($f), $mm);
    foreach (array_unique($mm[1]) as $key) {
        check(isset($es[$key]), "i18n: falta la clave {$key} (" . basename($f) . ')');
    }
}
check(I18n::negotiate('en-GB,en;q=0.9,es;q=0.8') === 'en', 'i18n: Accept-Language inglés');
check(I18n::negotiate('fr-FR,fr;q=0.9') === 'es', 'i18n: idioma no soportado → es');
check(I18n::negotiate('fr,es;q=0.5,en;q=0.4') === 'es', 'i18n: respeta q');
check((new I18n('es'))->money(123456) === '1.234,56 v€', 'i18n: dinero en castellano');
check((new I18n('en'))->money(-150000) === '−v€1,500', 'i18n: dinero en inglés');
check((new I18n('es'))->gameTime(1440 * 2 + 65) === 'Día 3 · 01:05', 'i18n: reloj de juego');

// 8. Reglas: distancias, viajes y plazos
$km = Geo::roadKm(39.4699, -0.3763, 40.4168, -3.7038); // Valencia - Madrid, ~300 km en línea recta
check($km > 340 && $km < 420, "geo: Valencia-Madrid por carretera ({$km} km)");
$q = Travel::quote('train', 378);
check($q['cost_cents'] === 500 + 13 * 378 && $q['duration_min'] === 30 + (int) ceil(378 / 110 * 60), 'viajes: presupuesto en tren');
check(!Travel::quote('plane', 200)['available'] && Travel::quote('plane', 900)['available'], 'viajes: avión solo desde 400 km');
check(JobBoard::allowedMinutes(300) > 300 / 65 * 60, 'trabajos: el plazo cubre la conducción');
check(JobBoard::allowedMinutes(1300) >= 1300 / 65 * 60 + 660, 'trabajos: un porte largo incluye el descanso diario');

// 8b. Economía: que conducir para otros dé para vivir y tener camión propio compense
use Ets2Economy\Domain\Economy;
$month = 4200;
$freight = $month * 215;
$driver = Economy::pay($freight, false);
check($driver === (int) round($freight * 0.45) && Economy::pay($freight, true) === $freight, 'economía: el asalariado cobra su parte y el dueño todo');
$owner = $freight - Economy::fuel($month) - 10 * $month - 10 * $month - 25000; // peajes, mantenimiento y seguro a terceros con carga
check($owner - 66000 > $driver, 'economía: con camión propio y la cuota de uno usado se gana más que de asalariado');
check($owner - 145000 > 0.95 * $driver, 'economía: con la cuota de uno nuevo no se pierde frente al asalariado');
check(Economy::fuel(100, 30) === 30 * 135 && Economy::fuel(100, 1) === 15 * 135 && Economy::fuel(100) === 32 * 135, 'economía: gasóleo medido, mínimo y estimado');
check(Economy::fine('red_signal') === 10000 && Economy::fine('otra') === 5000, 'economía: multas por infracción');

// 9. Mercado de vehículos: valoración y precios
use Ets2Economy\Domain\VehicleMarket;
use Ets2Economy\Web\App;
$nv = 12000000; // 120.000 €
check(VehicleMarket::dealerOffer($nv, 0) < $nv, 'mercado: el concesionario paga menos que el valor a nuevo incluso a 0 km');
check(VehicleMarket::dealerOffer($nv, 0) === (int) floor($nv * VehicleMarket::RESIDUAL_MAX), 'mercado: oferta a 0 km = 85 %');
$prev = PHP_INT_MAX;
$monotone = true;
foreach ([0, 50000, 200000, 500000, 900000, 1500000] as $km) {
    $o = VehicleMarket::dealerOffer($nv, $km);
    $monotone = $monotone && $o < $prev;
    $prev = $o;
}
check($monotone, 'mercado: la oferta baja con los kilómetros');
use Ets2Economy\Domain\Garages;
use Ets2Economy\Domain\Rentals;
check(Rentals::vehicleRent(12000000) === 180000 && Rentals::vehicleRent(100000) === Rentals::VEHICLE_MIN_CENTS, 'alquiler: 1,5 % al mes con mínimo');
check(Rentals::garageRent(14000000) === 70000, 'alquiler: garaje al 0,5 % al mes');
check(Garages::value(10000000, 5) === 15500000 && Garages::buyback(10000000, 3) === 8500000, 'garajes: valor ampliado y recompra');
check(VehicleMarket::askingPrices(500000, 0) === [500000, null] && VehicleMarket::askingPrices(0, 9000) === [null, 9000], 'anuncios: venta, alquiler o los dos');
foreach ([[0, 0], [50, 0], [500000, 50]] as $pair) {
    try {
        VehicleMarket::askingPrices(...$pair);
        check(false, 'anuncios: precio no válido ' . implode('/', $pair));
    } catch (\Ets2Economy\Domain\GameError) {
        check(true, 'anuncios: precio no válido');
    }
}
check(VehicleMarket::dealerOffer($nv, 400000) > 0.40 * $nv && VehicleMarket::dealerOffer($nv, 400000) < 0.50 * $nv, 'mercado: 400.000 km ≈ 44 %');
check(VehicleMarket::dealerOffer($nv, 9000000) === (int) floor($nv * VehicleMarket::RESIDUAL_MIN), 'mercado: suelo de valor residual');
check(VehicleMarket::dealerOffer($nv, 300000, 0.4) < VehicleMarket::dealerOffer($nv, 300000), 'mercado: el desgaste baja la oferta');
check(VehicleMarket::dealerPrice($nv, 300000) > VehicleMarket::dealerOffer($nv, 300000), 'mercado: el concesionario revende con margen');
check(VehicleMarket::dealerPrice($nv, 0) <= 0.95 * $nv, 'mercado: un usado nunca cuesta más del 95 % del nuevo');
check(App::cents('45.000') === 4500000 && App::cents('45000,50') === 4500050 && App::cents('1.250,5 €') === 125050 && App::cents('1.250,5 v€') === 125050 && App::cents('v€45') === 4500 && App::cents('abc') === 0,
    'mercado: importes escritos por el jugador');

// Préstamos: cuotas, TAE y estudio
use Ets2Economy\Domain\Banking;
use Ets2Economy\Domain\Banks;
use Ets2Economy\Domain\Finance;
use Ets2Economy\Domain\Loans;
check(Loans::installment(10000000, 600, 60) === 193329, 'préstamos: 100.000 al 6 % en 60 meses son 1.933,29 al mes');
$rows = Loans::schedule(10000000, 600, 60);
check(count($rows) === 60 && array_sum(array_column($rows, 'principal')) === 10000000, 'préstamos: el cuadro devuelve justo el capital');
check($rows[0]['interest'] === 50000 && $rows[59]['interest'] < 1000, 'préstamos: los intereses bajan con el capital');
check(array_column(Loans::schedule(100000, 0, 12), 'interest') === array_fill(0, 12, 0), 'préstamos: deuda reclamada sin intereses');
check(count(Loans::schedule(5000000, 600, 60, 193329)) < 60, 'préstamos: con la misma cuota y menos capital se acaba antes');
$apr = Loans::apr(10000000, 0, 600, 60);
check(abs($apr - 0.061678) < 0.0001, "préstamos: TAE sin comisión de un 6 % TIN ({$apr})");
check(Loans::apr(10000000, 100000, 600, 60) > $apr, 'préstamos: la comisión sube la TAE');
$asset = ['type' => 'listing', 'used' => true, 'km' => 400000, 'price' => 3000000, 'value' => 3000000];
$driver = ['deliveries' => 12, 'reputation' => 12, 'on_time' => 0, 'missed' => 0, 'overdue' => 0, 'seized' => 0, 'income' => 290000, 'installments' => 0, 'cash' => 1000000];
$ok = Loans::study($asset, $driver, 900000, 36);
check($ok['reasons'] === [] && $ok['quota'] > 60000 && $ok['quota'] < 72000, 'préstamos: un novato puede financiar un usado de 30.000');
$why = static fn (array $a, array $d, int $down = 900000, int $m = 36): array => Loans::study($a + $asset, $d + $driver, $down, $m)['reasons'];
check($why([], ['deliveries' => 9]) === ['deliveries'], 'préstamos: pide experiencia');
check($why([], ['installments' => 90000]) === ['ratio'], 'préstamos: cuentan las cuotas que ya paga');
check($why([], ['overdue' => 1, 'missed' => 1]) === ['overdue'], 'préstamos: con cuotas sin pagar, no');
check($why([], ['seized' => 1]) === ['seized'], 'préstamos: con un embargo reciente, no');
check($why(['km' => 900000], []) === ['km'], 'préstamos: demasiados kilómetros');
check($why([], [], 800000) === ['down'], 'préstamos: entrada mínima del 30 % en usados');
check($why([], ['cash' => 900000]) === ['cash'], 'préstamos: hace falta la entrada y la comisión');
check($why([], ['missed' => 4]) === ['score'], 'préstamos: los impagos bajan la puntuación');
check(Loans::minDown(['price' => 5000000] + $asset) === 2900000, 'préstamos: lo que supera la tasación lo pone el comprador');
check(max(Loans::terms(true)) === 60 && max(Loans::terms(false)) === 84, 'préstamos: plazo más corto en usados');

// Bancos: condiciones, demanda, depósitos, fondos y categorías del resumen
check(count(Banks::ALL) === 10 && count(array_unique(array_column(Banks::ALL, 'country'))) === 10, 'bancos: diez, cada uno de un país');
foreach (array_keys(Banks::ALL) as $code) {
    [$person, $company, $full, $empty] = [Banks::terms($code, 'player'), Banks::terms($code, 'company'), Banks::terms($code, 'player', 1.0), Banks::terms($code, 'player', -1.0)];
    check($company['loan'] < $person['loan'] && $company['savings'] >= $person['savings'] && $company['debt'] > $person['debt'] && $company['card'] > $person['card'], "bancos: {$code}, mejor para empresas");
    check($full['loan'] > $person['loan'] && $empty['loan'] < $person['loan'] && $full['savings'] < $empty['savings'] && $full['debt'] < $empty['debt'], "bancos: {$code}, la demanda mueve las condiciones");
    foreach ([$person, $company, $full, $empty] as $t) {
        // Nunca sale a cuenta pedir prestado para ahorrar
        check(Banks::loanRange($t)[0] > 0 && max($t['deposits']) < Banks::loanRange($t)[0] && $t['savings'] < Banks::loanRange($t)[0] && $t['card_rate'] > Banks::loanRange($t)[1], "bancos: {$code}, prestar cuesta más de lo que da el ahorro");
    }
}
check(Banks::demand(0, 0) === 0.0 && Banks::demand(0, 100) < 0 && Banks::demand(100, 100) === 1.0, 'bancos: demanda');
check(Banking::depositInterest(1_000_000, 300, 12) === 30_000, 'depósito: 10.000 al 3 % en un año dan 300');
check(abs(Banking::fundReturn('bonds', 100, 0.0) * 12 - 0.02) < 1e-9 && Banking::fundReturn('electric', 0, -9.0) > -0.2, 'fondos: media menos comisión y caída limitada');
foreach (['job' => 'jobs', 'fine' => 'fines', 'insurance_premium' => 'insurance', 'bank_interest' => 'interest', 'card_interest' => 'bank', 'loan_payment' => 'bank', 'vehicle_new' => 'vehicles', 'grant' => 'grant', 'nada' => 'other'] as $type => $category) {
    check(Finance::category($type) === $category && isset(BankPages::ICONS[$category]), "resumen: {$type} es {$category}");
}
check(array_diff(array_keys(Finance::CATEGORIES), array_keys(BankPages::ICONS)) === [], 'resumen: cada categoría tiene icono');

// Seguros: primas, revisión anual y reclamación por la carga
use Ets2Economy\Domain\Insurance;
check(Insurance::base('full', 'truck', 20000000) === 700000 && Insurance::base('full', 'truck', 5000000) === 350000, 'seguros: todo riesgo, 3,5 % del valor con un mínimo');
check(Insurance::premium(180000, 125, 10) === 247500, 'seguros: prima con coeficiente y recargo');
$clean = ['bonus' => 100, 'clean_years' => 0, 'floor_years' => 0, 'claims' => 0, 'offences' => 0];
check(Insurance::review($clean, true)['bonus'] === 95 && Insurance::review($clean, false)['bonus'] === 100, 'seguros: un año limpio solo cuenta estando asegurado');
check(Insurance::review(['claims' => 2] + $clean, true)['bonus'] === 156, 'seguros: dos partes, 1,25 por 1,25');
check(Insurance::review(['claims' => 50] + $clean, true)['bonus'] === Insurance::BONUS_MAX, 'seguros: tope del coeficiente');
check(Insurance::review(['bonus' => 50, 'floor_years' => 3, 'claims' => 1] + $clean, true)['bonus'] === 50, 'seguros: primer parte perdonado tras 3 años en el mínimo');
check(Insurance::review(['bonus' => 195, 'clean_years' => 1] + $clean, true)['bonus'] === 100, 'seguros: dos años limpios borran la subida');
check(Insurance::review(['offences' => 75] + $clean, true)['surcharge'] === Insurance::SURCHARGE_MAX, 'seguros: tope del recargo por multas');
for ($d = $clean, $y = 0; $y < 20; $y++) {
    $d = Insurance::review($d, true);
}
check($d['bonus'] === Insurance::BONUS_MIN, 'seguros: el coeficiente no baja del mínimo');
check(Insurance::goodsClaim(0.029, 20000, 100000) === 0 && Insurance::goodsClaim(0.05, 20000, 100000) === 100000 && Insurance::goodsClaim(0.5, 20000, 100000) === 200000,
    'seguros: la carga se reclama desde el 3 % y como mucho dos fletes');

// 10. Seguridad: TOTP (vectores de la RFC 6238), cifrado de secretos, QR, contraseñas y cabeceras
use Ets2Economy\Security\Auth;
use Ets2Economy\Security\Headers;
use Ets2Economy\Security\Passwords;
use Ets2Economy\Security\QrCode;
use Ets2Economy\Security\SecretBox;
use Ets2Economy\Security\Totp;
use Ets2Economy\Domain\GameError;

$rfc = Totp::base32Encode('12345678901234567890');
check($rfc === 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 'totp: base32 de la clave de la RFC');
check(Totp::base32Decode($rfc) === '12345678901234567890', 'totp: base32 ida y vuelta');
foreach ([59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924', 2000000000 => '279037'] as $t => $want) {
    check(Totp::code($rfc, Totp::step($t)) === $want, "totp: RFC 6238 en t={$t}");
}
$sec = Totp::newSecret();
check(strlen($sec) === 32 && strlen(Totp::base32Decode($sec)) === 20, 'totp: secreto de 160 bits');
$t = 1_700_000_000;
$c = Totp::code($sec, Totp::step($t));
check(Totp::verify($sec, $c, null, $t) === Totp::step($t), 'totp: acepta el código actual');
check(Totp::verify($sec, substr($c, 0, 3) . ' ' . substr($c, 3), null, $t) !== null, 'totp: admite espacios');
check(Totp::verify($sec, Totp::code($sec, Totp::step($t) - 1), null, $t) !== null, 'totp: tolera 30 s de desfase');
check(Totp::verify($sec, Totp::code($sec, Totp::step($t) - 3), null, $t) === null, 'totp: rechaza códigos viejos');
check(Totp::verify($sec, $c, Totp::step($t), $t) === null, 'totp: un código no se puede reutilizar');
check(Totp::verify($sec, 'abcdef', null, $t) === null && Totp::verify($sec, '12345', null, $t) === null, 'totp: formato');
$uri = Totp::uri($sec, 'jorge@example.com', 'ETS2 Economy');
check(str_starts_with($uri, 'otpauth://totp/ETS2%20Economy:jorge%40example.com?secret=' . $sec . '&issuer=ETS2%20Economy'), 'totp: URI otpauth');

$box = new SecretBox(str_repeat('k', 64), 'test');
$enc = $box->encrypt($sec);
check($enc !== $box->encrypt($sec) && $box->decrypt($enc) === $sec, 'cifrado: ida y vuelta con IV aleatorio');
$bad = substr($enc, 0, -2) . (substr($enc, -2, 1) === 'A' ? 'B' : 'A') . substr($enc, -1);
$threw = false;
try { $box->decrypt($bad); } catch (\RuntimeException) { $threw = true; }
check($threw, 'cifrado: detecta datos manipulados');
$threw = false;
try { (new SecretBox(str_repeat('z', 64), 'test'))->decrypt($enc); } catch (\RuntimeException) { $threw = true; }
check($threw, 'cifrado: otra clave no descifra');
$threw = false;
try { new SecretBox('corta', 'x'); } catch (\RuntimeException) { $threw = true; }
check($threw, 'cifrado: exige app_key de 32 caracteres');

$qr = QrCode::encode($uri);
check($qr->version >= 5 && $qr->version <= 10 && count($qr->matrix()) === $qr->version * 4 + 17, 'qr: versión y tamaño');
$m = $qr->matrix();
check($m[0][0] && $m[0][6] && !$m[1][1] && $m[3][3] && $m[count($m) - 8][8], 'qr: patrones de posición y módulo oscuro');
check(str_contains($qr->svg(200, 'a"b'), 'aria-label="a&quot;b"'), 'qr: svg escapa la etiqueta');

$pwErr = static function (string $pw, string $email = 'jorge@example.com', string $name = 'Grupo Alba'): ?string {
    try {
        Passwords::check($pw, $email, $name, false);
        return null;
    } catch (GameError $e) {
        return $e->getMessage();
    }
};
check($pwErr('corta') === 'err.password', 'contraseña: mínimo 10');
check($pwErr(str_repeat('ab3', 70)) === 'err.password_long', 'contraseña: máximo 200 bytes');
check($pwErr('Password123') === 'err.password_weak' && $pwErr('1234567890') === 'err.password_weak', 'contraseña: rechaza las comunes');
check($pwErr('aaaaabbbbb') === 'err.password_weak' && $pwErr('abcdefghijk') === 'err.password_weak', 'contraseña: rechaza triviales');
check($pwErr('jorge-camiones-2026') === 'err.password_personal' && $pwErr('migrupoalba99') === 'err.password_personal', 'contraseña: sin correo ni nombre');
check($pwErr('caballo correcto grapa batería') === null, 'contraseña: acepta una frase larga');
check(Passwords::needsRehash(password_hash('x', PASSWORD_BCRYPT, ['cost' => 4])) === defined('PASSWORD_ARGON2ID'), 'contraseña: rehash de hashes antiguos');
check(password_verify('caballo correcto', Passwords::hash('caballo correcto')), 'contraseña: hash verificable');

check(Auth::normalizeRecovery('K7M2-9QXP-C4TR') === 'k7m29qxpc4tr' && Auth::normalizeRecovery('123456') === null, 'recuperación: normaliza códigos');
check(Auth::browser('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36') === 'Chrome · Windows', 'actividad: navegador resumido');
check(!str_contains(Headers::CSP, "script-src 'self' 'unsafe-inline'") && str_contains(Headers::CSP, "frame-ancestors 'none'"), 'cabeceras: CSP sin scripts en línea ni marcos');
use Ets2Economy\Domain\Dlcs;
check(Dlcs::codeOf('dlc_iberia.scs') === 'eut2_iberia' && Dlcs::codeOf('dlc_balkan_e.scs') === 'eut2_balkane' && Dlcs::codeOf('dlc_polar.scs') === 'eut2_nordic', 'dlc: fichero a código');
$rel = sys_get_temp_dir() . '/ets2e-rel-' . bin2hex(random_bytes(4));
mkdir($rel);
$release = new \Ets2Economy\Domain\ClientRelease($rel);
check($release->latest() === null && !$release->outdated(null), 'programa: sin versión publicada no se exige ninguna');
$exes = ['ETS2Economy.exe', 'ETS2Economy-0.9.0.exe', 'ETS2Economy-0.10.0.exe', 'ETS2Economy-x.exe'];
foreach ($exes as $f) {
    touch("{$rel}/{$f}");
}
check($release->latest()['file'] === 'ETS2Economy-0.10.0.exe', 'programa: la versión más alta');
check($release->outdated(null) && $release->outdated('0.9.0') && $release->outdated('x') && !$release->outdated('0.10.0') && !$release->outdated('0.11.0'), 'programa: rechaza las antiguas');
foreach ($exes as $f) {
    unlink("{$rel}/{$f}");
}
rmdir($rel);
check(Dlcs::codeOf('base.scs') === null && Dlcs::codeOf('../dlc_x.scs') === null, 'dlc: ignora otros ficheros');
$inline = [];
foreach ($files as $f) {
    if (preg_match('/<script(?![^>]*\b(src=|type="application\/(ld\+)?json"))[^>]*>/', (string) file_get_contents($f))) {
        $inline[] = basename($f);
    }
    if (preg_match('/\son(click|load|submit|change|error|input)=/', (string) file_get_contents($f))) {
        $inline[] = basename($f) . ' (on*)';
    }
}
check($inline === [], 'cabeceras: ninguna plantilla usa scripts en línea, que la CSP bloquearía: ' . implode(', ', $inline));
foreach (['Players.php', 'Accounts.php'] as $f) {
    check(!str_contains((string) file_get_contents(__DIR__ . '/../src/Domain/' . $f), 'PASSWORD_DEFAULT'), "contraseña: {$f} usa Passwords::hash");
}

// Datos de carga de ETS2: coinciden con la migración y con las ciudades de la web
use Ets2Economy\Game\Freight;
use Ets2Economy\Game\JobOffers;
$freight = require __DIR__ . '/../src/Game/data/freight.php';
preg_match_all("/^ \\('(\\w+)', /m", (string) file_get_contents(__DIR__ . '/../migrations/0023_cargas_del_juego.sql'), $inserted);
check($inserted[1] === Freight::cargos(), 'cargas: la migración y los datos del juego tienen las mismas');
$badTrailer = array_filter($freight['cargos'], static fn ($c) => $c[0] < 1 || array_filter($c[1], static fn ($t) => !str_starts_with($t[0], 'scs_') || !str_starts_with($t[1], 'scs.')));
check($badTrailer === [], 'cargas: solo remolques del juego base');
$orphans = [];
foreach ($freight['cities'] as $c => $_) {
    $sends = array_merge(...array_map(Freight::sends(...), Freight::companies($c)));
    if (!$sends || array_diff($sends, Freight::cargos())) {
        $orphans[] = $c;
    }
}
check($orphans === [], 'cargas: todas las ciudades tienen algo que enviar: ' . implode(', ', $orphans));
check(Freight::companies('no_existe') === [] && Freight::companyName('acc') === 'ACC' && Freight::cargo('no_existe') === null, 'cargas: lo desconocido no falla');

// Ofertas en la partida
$offer = static fn (string $id, string $cargo, int $time) => "job_offer_data : {$id} {\n target: \"otra.lyon\"\n expiration_time: {$time}\n urgency: 1\n shortest_distance_km: 9\n ferry_time: 1\n ferry_price: 1\n cargo: {$cargo}\n"
    . " company_truck: \"x\"\n trailer_variant: trailer.x\n trailer_definition: trailer_def.x\n units_count: 3\n fill_ratio: 1\n trailer_place: 0\n}\n";
$event = static fn (string $id, int $time, string $company, int $n) => "economy_event : {$id} {\n time: {$time}\n unit_link: company.volatile.{$company}\n param: {$n}\n}\n";
$company = static fn (string $id, string $offers) => "company : company.volatile.{$id} {\n{$offers} discovered: false\n}\n";
$game = SiiDocument::parse("SiiNunit\n{\neconomy : e {\n event_queue: q\n game_time: 1000\n}\n"
    . $company('acc.murcia', " job_offer: 2\n job_offer[0]: o0\n job_offer[1]: o1\n") . $company('otra.lyon', " job_offer: 1\n job_offer[0]: o2\n")
    . $offer('o0', 'cargo.a', 1100) . $offer('o1', 'cargo.b', 1200) . $offer('o2', 'cargo.c', 1300)
    . $event('v0', 1100, 'acc.murcia', 0) . $event('v1', 1200, 'acc.murcia', 1) . $event('v2', 1300, 'otra.lyon', 0)
    . "economy_event_queue : q {\n data: 3\n data[0]: v0\n data[1]: v1\n data[2]: v2\n}\n}\n");
$offers = new JobOffers($game);
check($offers->known(), 'ofertas: la partida tiene empresas');
$offers->clear();
check($game->get('o1', 'cargo') === 'null' && $game->get('o1', 'expiration_time') === 'nil' && $game->get('o1', 'fill_ratio') === '1', 'ofertas: vaciadas como las deja el juego');
$job = ['id' => 5, 'cargo' => 'corks', 'from_city' => 'murcia', 'from_company' => 'no_instalada', 'to_city' => 'lyon', 'to_company' => 'otra', 'distance_km' => 404];
check($offers->put($job) === ['from' => 'acc', 'to' => 'otra'], 'ofertas: si la empresa no está, usa otra de la ciudad');
check($game->get('o0', 'cargo') === 'cargo.corks' && $game->get('o0', 'target') === '"otra.lyon"' && $game->get('o0', 'units_count') === (string) Freight::cargo('corks')['units'], 'ofertas: trabajo escrito');
check($game->get('v0', 'time') === $game->get('o0', 'expiration_time') && $game->get('q', 'data') === ['v1', 'v2', 'v0'], 'ofertas: el evento de caducidad cambia de sitio en la cola');
check($offers->put(['to_city' => 'sin_empresas'] + $job) === null, 'ofertas: sin empresas en el destino no se escribe');
check(!(new JobOffers(SiiDocument::parse("SiiNunit\n{\n}\n")))->known(), 'ofertas: la partida inicial no tiene empresas');

// Precios de los garajes: todos los países del mapa tienen precio y ninguna ciudad está mal escrita ni repetida
$sql = (string) file_get_contents(__DIR__ . '/../migrations/0016_precios_garajes.sql');
$tsv = array_map(static fn (string $l) => explode('|', $l), array_slice(file(__DIR__ . '/../../tools/mapgen/cities.tsv', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), 1));
preg_match_all("/\\('(\\w+)', \\d+\\)/", $sql, $priced);
check(array_diff(array_column($tsv, 3), $priced[1]) === [], 'garajes: todos los países tienen precio');
preg_match_all('/c\.code IN \((.*?)\)/s', $sql, $groups);
preg_match_all("/'(\\w+)'/", implode(',', $groups[1]), $codes);
check(array_diff($codes[1], array_column($tsv, 0)) === [], 'garajes: códigos de ciudad existentes: ' . implode(', ', array_diff($codes[1], array_column($tsv, 0))));
check(count($codes[1]) === count(array_unique($codes[1])), 'garajes: cada ciudad en un solo grupo');

// Mapa en directo: posiciones reales de ETS2 en Murcia, y ciudades del juego en Reino Unido, Islandia y Berlín (coordenadas de ETS2)
$at = array_column($tsv, null, 0);
foreach ([['murcia', -55486.352, 64721.134], ['london', -39546.9, -11564.2], ['reykjavik', -73021.5, -98952.6], ['berlin', 10070.25, -9794.414]] as [$code, $x, $z]) {
    [$mx, $my] = MapProjection::fromGame($x, $z);
    [$cx, $cy] = MapProjection::point((float) $at[$code][5], (float) $at[$code][6]);
    check(hypot($mx - $cx, $my - $cy) < 5, "mapa: la posición del juego en {$code} cae sobre la ciudad");
}
[$lat, $lon] = MapProjection::geo(...MapProjection::point(40.0, -3.0));
check(abs($lat - 40) < 0.02 && abs($lon + 3) < 0.02, 'mapa: geo() es la inversa de point()');
// Rutas por las carreteras del juego: entre ciudades de todos los DLC, y con una distancia parecida a la real
$city = static fn (string $c): array => MapProjection::point((float) $at[$c][5], (float) $at[$c][6]);
$roads = require __DIR__ . '/../src/Domain/data/roads.php';
$links = [];
foreach ($roads['edges'] as [$a, $b]) {
    $links[$a][] = $b;
    $links[$b][] = $a;
}
$seen = [0 => true];
for ($todo = [0]; $todo;) {
    foreach ($links[array_pop($todo)] as $n) {
        if (!isset($seen[$n])) {
            $seen[$n] = true;
            $todo[] = $n;
        }
    }
}
check(count($seen) * 2 === count($roads['nodes']), 'rutas: toda la red está unida');
$cells = [];
for ($i = 0, $n = count($roads['nodes']); $i < $n; $i += 2) {
    $cells[(int) ($roads['nodes'][$i] / 100) . ',' . (int) ($roads['nodes'][$i + 1] / 100)] = true;
}
$far = array_filter(array_keys($at), static function (string $c) use ($cells, $city): bool {
    [$x, $y] = array_map(static fn (float $v): int => (int) ($v / 10), $city($c));
    foreach ([-1, 0, 1] as $i) {
        foreach ([-1, 0, 1] as $j) {
            if (isset($cells[($x + $i) . ',' . ($y + $j)])) {
                return false;
            }
        }
    }
    return true;
});
check($far === [], 'rutas: la red pasa por todas las ciudades; faltan ' . implode(', ', $far));
foreach ([['valencia', 'berlin', 1800, 2300], ['madrid', 'paris', 1100, 1400], ['london', 'warszawa', 1450, 1850]] as [$a, $b, $min, $max]) {
    $r = RoadMap::route($city($a), $city($b));
    check($r['km'] > $min && $r['km'] < $max, "rutas: {$a}-{$b} son {$r['km']} km");
    check(hypot($r['points'][0][0] - $city($a)[0], $r['points'][0][1] - $city($a)[1]) < 8, "rutas: {$a}-{$b} sale de {$a}");
}
check(RoadMap::nearest([[0, 0], [10, 0], [10, 10]], 10, 5) === [0.0, 1, 0.75], 'rutas: punto más cercano de una línea');

// Historial de viajes: cada aviso del registro en una frase, también con datos incompletos o de tipos inesperados
$tv = new \Ets2Economy\Web\View(new I18n('es'), '', 'panel.trip', [], null);
check($tv->tripEvent('fine', ['fine.offence' => 'crash', 'fine.amount' => 80]) === 'Accidente · 100 v€', 'viajes: multa conocida');
check($tv->tripEvent('fine', ['fine.offence' => ['x']]) === 'Otra infracción · 50 v€', 'viajes: multa desconocida');
check($tv->tripEvent('cargo_damage', ['from' => 0, 'to' => 0.035]) === 'Del 0,0 % al 3,5 %', 'viajes: daños de la carga');
check($tv->tripEvent('tacho_infringement', ['code' => 'x', 'text_es' => 'Sin pausa']) === 'Sin pausa', 'viajes: infracción del tacógrafo');
check($tv->tripEvent('truck_damage', ['parts' => ['cabin' => 0.0125, 'chassis' => 0.008]]) === 'Cabina +1,3 %, Chasis +0,8 %', 'viajes: golpe en el camión');
check($tv->tripDuration(['started_game_min' => 0, 'finished_game_min' => 665]) === null, 'viajes: sin hora de salida no se inventa la duración');
check($tv->tripCity(['from_name' => null, 'from_city' => 'san_x'], 'from') === 'San x', 'viajes: ciudad que la web no conoce');

// Tienda: compatibilidad de las piezas y cambios que arrastra una compra
use Ets2Economy\Domain\PartFit;
use Ets2Economy\Domain\Store;
$piece = static fn (int $id, string $slot, string $unit, int $euros, ?string $for = null) => ['id' => $id, 'slot' => $slot, 'unit' => $unit, 'code' => "{$slot}/{$unit}",
    'name' => $unit, 'name_en' => $unit, 'price_cents' => $euros * 100, 'suitable_for' => $for];
$stock = [
    'chassis' => [$piece(1, 'chassis', '4x2', 100), $piece(2, 'chassis', '6x2', 200), $piece(3, 'chassis', '8x4', 300)],
    'accessory/sideskirt' => [$piece(4, 'accessory/sideskirt', 'paint', 20, '4x2'), $piece(5, 'accessory/sideskirt', 'paint_6x2', 30, '6x2'), $piece(6, 'accessory/sideskirt', 'robust_6x2', 5, '6x2')],
    'accessory/f_bumper' => [$piece(7, 'accessory/f_bumper', 'paint', 40), $piece(8, 'accessory/f_bumper', 'low', 40)],
    'accessory/b_grill' => [$piece(9, 'accessory/b_grill', 'led', 10, 'paint,low'), $piece(10, 'accessory/b_grill', 'badge', 10, 'v8')],
    'r_hub' => [$piece(11, 'r_hub', 'hub', 10, '*')],
    'r_tire' => [$piece(12, 'r_tire', 'wide', 10, '4x2')],
];
$fit = new PartFit($stock, PartFit::unitsOf(['accessory/c_badge/v8', 'wheel/r_disc/steel']));
$on = ['chassis' => $stock['chassis'][0], 'accessory/sideskirt' => $stock['accessory/sideskirt'][0]];
check(PartFit::unitsOf(['wheel/trailer_wheel/r_tire/x', 'badge/a']) === ['trailer_wheel/r_tire' => ['x'], 'badge' => ['a']], 'tienda: hueco de un código del juego');
check($fit->supports($stock['accessory/b_grill'][0]) === ['accessory/f_bumper'] && !$fit->fits($stock['accessory/b_grill'][0], $on),
    'tienda: un faldón que se llama igual que el parachoques no vale como parachoques');
check($fit->fits($stock['r_hub'][0], []) && $fit->fits($stock['chassis'][0], []), 'tienda: sin lista o con * encaja siempre');
check($fit->fits($stock['accessory/b_grill'][1], $on, ['accessory/c_badge' => ['v8']]) && !$fit->fits($stock['accessory/b_grill'][1], $on), 'tienda: cuentan las piezas de serie que no se venden');
$c = Store::consequences($fit, $on, 'chassis', $stock['chassis'][1], $stock, []);
check(array_column(array_column($c['replaced'], 'new'), 'id') === [5] && $c['removed'] === [], 'tienda: cambiar el chasis cambia el faldón por el más parecido, no por el más barato');
$c = Store::consequences($fit, $on, 'chassis', $stock['chassis'][2], $stock, []);
check($c['replaced'] === [] && array_column($c['removed'], 'id') === [4], 'tienda: si no hay faldón compatible, se quita');
$c = Store::consequences($fit, ['accessory/sideskirt' => $stock['accessory/sideskirt'][1]] + $on, 'accessory/f_bumper', $stock['accessory/f_bumper'][0], $stock, []);
check($c === ['replaced' => [], 'removed' => []], 'tienda: lo que ya no encajaba de fábrica no se toca');
$threw = null;
try { Store::consequences($fit, $on + ['r_tire' => $stock['r_tire'][0]], 'chassis', $stock['chassis'][1], $stock, []); } catch (GameError $e) { $threw = $e->getMessage(); }
check($threw === 'err.part_no_replacement', 'tienda: no deja el camión sin ruedas');
check(Store::renews('engine') === 'engine' && Store::renews('trailer_wheel/r_tire') === 'wheels' && Store::renews('accessory/tank') === null, 'tienda: qué queda a estrenar');
check(Store::category('accessory/toyhang') === 'decor' && Store::category('trailer_wheel/f_hub') === 'wheels' && Store::category('accessory/sideskirt') === 'exterior', 'tienda: secciones');

check($tv->vehicleLog(['kind' => 'upgrade', 'data' => ['slot' => 'engine', 'name' => 'DC13']]) === 'Motor: DC13', 'tienda: la compra en el historial del vehículo');

$frame = [
    'chassis' => [$piece(20, 'chassis', 'chassis', 100), $piece(21, 'chassis', 'ch_3_15', 200)],
    'body' => [$piece(22, 'body', 'dryliner', 50), $piece(23, 'body', 'dryliner_15', 70)],
    'accessory/r_bumper' => [$piece(24, 'accessory/r_bumper', 'bumper', 5)],
];
$fit = new PartFit($frame, [], new TrailerParts('krone.dryliner'));
$short = ['chassis' => $frame['chassis'][0], 'body' => $frame['body'][0]];
foreach (['chassis' => ['chassis', 23], 'body' => ['body', 21]] as [$slot, $other]) {
    check(array_column(array_column(Store::consequences($fit, $short, $slot, $frame[$slot][1], $frame, [])['replaced'], 'new'), 'id') === [$other],
        "tienda: en un remolque, {$slot} arrastra la pieza que ETS2 exige");
}
$wrong = ['chassis' => $frame['chassis'][1]] + $short;
check(!$fit->pairs($wrong) && Store::consequences($fit, $wrong, 'accessory/r_bumper', $frame['accessory/r_bumper'][0], $frame, [])['replaced'] === [],
    'tienda: un parachoques no obliga a corregir una pareja que ya estaba mal');
$threw = null;
try { Store::consequences($fit, $short, 'chassis', $frame['chassis'][1], ['body' => [$frame['body'][0]]] + $frame, []); } catch (GameError $e) { $threw = $e->getMessage(); }
check($threw === 'err.part_no_replacement', 'tienda: no vende un chasis sin caja que le valga');

// Taller y desgaste
use Ets2Economy\Domain\VehicleState;
use Ets2Economy\Domain\Workshop;
check(VehicleState::plate('1234 BCD|spain') === '1234BCD' && VehicleState::plate(' 1234-bcd ') === '1234BCD' && VehicleState::plate(null) === '', 'taller: matrícula de la partida y de la web');
$wear = VehicleState::kmWear('truck', 1000, false);
check(array_keys($wear) === VehicleState::PARTS['truck'] && abs($wear['wheels'] - 0.01) < 1e-9, 'taller: desgaste por kilómetros');
$late = VehicleState::kmWear('truck', 1000, true);
check($late['engine'] === $wear['engine'] * VehicleState::OVERDUE_FACTOR && $late['wheels'] === $wear['wheels'], 'taller: sin revisión se gastan más motor y caja');
check(VehicleState::serviceIn(['last_service_km' => 1000, 'odometer_km' => 32000]) === -1000, 'taller: revisión pasada');
check(array_keys(VehicleState::wear(['kind' => 'trailer', 'wear_body' => '0.2'])) === ['body', 'chassis', 'wheels'], 'taller: piezas de un remolque');
check(Workshop::repairCost(['chassis' => 2000000, 'wheels' => 500000], ['chassis' => 0.1, 'wheels' => 0.1]) === 100000, 'taller: piezas reparadas y neumáticos en proporción');
check($tv->vehicleLog(['kind' => 'damage', 'data' => ['parts' => ['cabin' => 0.045]]]) === 'Cabina +4,5 %' && $tv->vehicleLog(['kind' => 'repair', 'data' => ['parts' => ['engine' => 0.1]]]) === 'Motor −10,0 %'
    && $tv->vehicleLog(['kind' => 'fine', 'data' => []]) === 'Otra infracción', 'taller: historial del vehículo');
foreach (['damage', 'fine', 'repair', 'renew', 'service', 'charge', 'upgrade'] as $k) {
    check($tv->t('vlog.' . $k) !== 'vlog.' . $k, "taller: nombre del apunte {$k}");
}

// Camión y garajes de la web en la partida
$unit = static fn (string $class, string $id, string $body) => "{$class} : {$id} {\n{$body}}\n";
$truckless = "SiiNunit\n{\n" . $unit('company', 'company.volatile.acc.murcia', " job_offer: 0\n") . $unit('player', 'pl', " hq_city: murcia\n my_vehicles_mode: none\n my_vehicles: 1\n my_vehicles[0]: pv1\n assigned_vehicles_mode: none\n assigned_vehicles: pv0\n schedule_transfer_to_hq: false\n trailers: 1\n trailers[0]: rem\n trailer_utilization_logs: 1\n trailer_utilization_logs[0]: rlog\n trailer_defs: 1\n trailer_defs[0]: rdef\n trucks: 1\n trucks[0]: ajeno\n truck_profit_logs: 1\n truck_profit_logs[0]: plog\n drivers: 1\n drivers[0]: yo\n")
    . $unit('player_vehicles', 'pv0', " vehicle: ajeno\n stored_vehicle_placement: (0, 0, 0) (1; 0, 0, 0)\n trailer: null\n") . $unit('player_vehicles', 'pv1', " vehicle: ajeno\n stored_vehicle_placement: (0, 0, 0) (1; 0, 0, 0)\n trailer: null\n")
    . $unit('vehicle', 'ajeno', " engine_wear: 0\n engine_wear_unfixable: 0\n accessories: 1\n accessories[0]: acc0\n odometer: 5\n license_plate: \"0000 AAA|spain\"\n wheels_wear: 0\n wheels_wear_unfixable: 0\n") . $unit('vehicle_accessory', 'acc0', " data_path: \"x\"\n")
    . $unit('profit_log', 'plog', " stats_data: 0\n")
    . $unit('garage', 'garage.murcia', " vehicles: 1\n vehicles[0]: ajeno\n drivers: 1\n drivers[0]: yo\n trailers: 1\n trailers[0]: rem\n status: 6\n")
    . $unit('trailer', 'rem', " trailer_definition: rdef\n slave_trailer: rem2\n is_private: true\n trailer_body_wear: 0\n trailer_body_wear_unfixable: 0\n accessories: 0\n odometer: 9\n license_plate: \"1111 BBB|spain\"\n chassis_wear: 0\n chassis_wear_unfixable: 0\n wheels_wear: 0\n wheels_wear_unfixable: 0\n")
    . $unit('trailer', 'rem2', " trailer_definition: null\n slave_trailer: null\n accessories: 1\n accessories[0]: acc1\n") . $unit('vehicle_accessory', 'acc1', " data_path: \"x\"\n")
    . $unit('trailer_def', 'rdef', " trailer: \"\"\n") . $unit('trailer_utilization_log', 'rlog', " entries: 0\n")
    . $unit('garage', 'garage.madrid', " vehicles: 0\n drivers: 0\n trailers: 0\n status: 0\n") . $unit('garage', 'garage.lyon', " vehicles: 5\n vehicles[0]: null\n vehicles[1]: null\n vehicles[2]: null\n vehicles[3]: null\n vehicles[4]: null\n drivers: 5\n drivers[0]: null\n drivers[1]: null\n drivers[2]: null\n drivers[3]: null\n drivers[4]: null\n trailers: 0\n status: 3\n") . "}\n";
$worn = static fn (float $w): array => ['wear' => $w, 'unfixable' => $w / 4];
$mine = ['model' => 'daf.xd', 'plate' => '1234 BCD', 'odometer_km' => 54321, 'parts' => ['chassis/6x2g_sl' => ['unit' => '6x2g_sl', 'suitable' => [], 'usable' => true]], 'paint_color' => null,
    'wear' => ['engine' => $worn(0.05), 'transmission' => $worn(0.0), 'cabin' => $worn(0.0), 'chassis' => $worn(0.0), 'wheels' => $worn(0.2)]];
$save = SiiDocument::parse($truckless);
$put = new OwnedVehicles($save);
$put->apply($mine);
$own = $save->get('pl', 'trucks')[0];
check(count($save->get('pl', 'trucks')) === 1 && $own !== 'ajeno' && $save->byId('ajeno') === null && $save->byId('acc0') === null && $save->byId('plog') === null, 'camión: el comprado en el juego se va con sus piezas');
check($save->get('garage.murcia', 'vehicles') === [$own] && $save->get('pv0', 'vehicle') === $own && $save->get('pv1', 'vehicle') === $own && $save->get('pl', 'my_vehicles_mode') === 'truck', 'camión: en la sede y asignado al jugador');
check($save->get($own, 'license_plate') === '"1234 BCD|spain"' && $save->get($own, 'odometer') === '54321' && $save->get($own, 'engine_wear') === '0.05' && $save->get($own, 'wheels_wear') === ['0.2', '0.2', '0.2'], 'camión: matrícula, kilómetros y desgaste');
$pieces = array_map(static fn (string $id): string => (string) $save->get($id, 'data_path'), $save->get($own, 'accessories'));
check(in_array('"/def/vehicle/truck/daf.xd/chassis/6x2g_sl.sii"', $pieces, true) && count($pieces) > 10, 'camión: sus piezas y las de serie');
$again = SiiDocument::parse($save->toText());
(new OwnedVehicles($again))->apply(['odometer_km' => 60000] + $mine);
check($again->get('pl', 'trucks') === [$own] && $again->get($own, 'odometer') === '60000', 'camión: el mismo se actualiza, no se duplica');
(new OwnedVehicles($again))->apply(null);
check($again->get('pl', 'trucks') === '0' && $again->get('garage.murcia', 'vehicles') === ['null'] && $again->get('pv0', 'vehicle') === 'null' && !$again->unitsOf('vehicle') && !$again->unitsOf('vehicle_accessory'), 'camión: al dejarlo en la web desaparece entero');
check($save->get('pl', 'trailers') === '0' && !$save->unitsOf('trailer') && !$save->unitsOf('trailer_def') && !$save->unitsOf('trailer_utilization_log') && $save->get('garage.murcia', 'trailers') === '0', 'remolque: el comprado en el juego se va con los que lleva enganchados');
$stockParts = static function (string $model, string $config): array {
    $d = require __DIR__ . "/../src/Game/data/trailers/{$model}.php";
    $out = [];
    foreach (array_diff(array_merge(...$d['configs'][$config]), $d['free']) as $code) {
        $out[dirname($code)] = $code; // la web guarda una pieza por hueco
    }
    return array_map(static fn (string $c): array => ['unit' => substr((string) strstr($d['names'][$c], ':'), 1), 'suitable' => $d['suitable'][$c] ?? [], 'usable' => true], array_combine($out, $out));
};
$towed = ['model' => 'scs.box', 'plate' => 'R 1234 BBB', 'odometer_km' => 700, 'parts' => $stockParts('scs.box', 'scs_box_curt_double'), 'paint_color' => null,
    'wear' => ['body' => $worn(0.04), 'chassis' => $worn(0.0), 'wheels' => $worn(0.1)]];
$save = SiiDocument::parse($truckless);
(new OwnedVehicles($save))->apply($mine, $towed);
$head = $save->get('pl', 'trailers')[0];
$tail = $save->get($head, 'slave_trailer');
$def = $save->get('pl', 'trailer_defs')[0];
check(count($save->get('pl', 'trailers')) === 1 && $save->get('garage.murcia', 'trailers') === [$head] && $save->byId('rem') === null && $save->byId('rem2') === null, 'remolque: en la sede y sin los del juego');
check($tail !== 'null' && $save->get($tail, 'slave_trailer') === 'null' && $save->get($head, 'trailer_definition') === $def && $save->get($def, 'chain_type') === 'double', 'remolque: los dobles son dos enganchados');
check($save->get($head, 'trailer_body_wear') === '0.04' && count($save->get($head, 'wheels_wear')) + count($save->get($tail, 'wheels_wear')) === (int) $save->get($def, 'axles') && $save->get($head, 'license_plate') === '"R 1234 BBB|spain"', 'remolque: matrícula, desgaste y un neumático por eje');
$save->set('garage.murcia', 'trailers', '0'); // el jugador se lo ha llevado
$again = SiiDocument::parse($save->toText());
(new OwnedVehicles($again))->apply($mine, ['odometer_km' => 900] + $towed);
check($again->get('pl', 'trailers') === [$head] && $again->get($head, 'odometer') === '900' && $again->get('garage.murcia', 'trailers') === '0' && count($again->unitsOf('trailer')) === 2, 'remolque: el mismo se actualiza donde esté');
(new OwnedVehicles($again))->apply($mine);
check($again->get('pl', 'trailers') === '0' && $again->get('pl', 'trailer_defs') === '0' && !$again->unitsOf('trailer') && !$again->unitsOf('trailer_def'), 'remolque: al dejarlo en la web desaparece');
foreach (glob(__DIR__ . '/../src/Game/data/trailers/*.php') as $f) {
    $model = basename($f, '.php');
    $t = new TrailerParts($model);
    foreach ((require $f)['configs'] as $name => $chain) {
        $got = $t->chain($stockParts($model, $name));
        $strip = static fn (array $c): array => array_map(static fn (array $p): array => array_values(array_filter($p, static fn (string $x): bool => !str_starts_with($x, 'accessory/') && !str_starts_with($x, 'wheel/') && !str_starts_with($x, 'paint'))), $c);
        check(array_map(static fn ($c) => array_values(array_intersect($c, array_merge(...$strip($chain)))), $got) === array_map(static function ($c) { sort($c); return $c; }, $strip($chain))
            && (int) $t->definition($got)['axles'] === array_sum($t->axles($got)), "remolque: configuración {$name}");
    }
}
$box = new TrailerParts('scs.box');
$cut = $stockParts('scs.box', 'scs_box_curtain_3');
unset($cut[current(preg_grep('~^accessory/chs_f_l/~', array_keys($cut)))]);
$cut = array_filter($cut, static fn (string $c): bool => !str_starts_with($c, 'body/') && !str_starts_with($c, 'accessory/markers'), ARRAY_FILTER_USE_KEY)
    + ['body/reefer_136' => ['unit' => 'reefer_136', 'suitable' => [], 'usable' => true]];
$got = $box->chain($cut);
check($got[0]['body'] === 'body/reefer_136' && $box->definition($got)['body_type'] === 'refrigerated' && !isset($got[0]['accessory/chs_f_l']) && isset($got[0]['accessory/markers']), 'remolque: caja cambiada, accesorio quitado y piezas obligatorias');
$krone = new TrailerParts('krone.dryliner');
$long = array_filter($stockParts('krone.dryliner', 'krone_dryliner'), static fn (string $c): bool => !str_starts_with($c, 'body/') && !str_starts_with($c, 'chassis/'), ARRAY_FILTER_USE_KEY);
$swap = static fn (string ...$codes): array => $krone->chain($long + array_fill_keys($codes, ['unit' => '', 'suitable' => [], 'usable' => true]))[0];
$stock15 = array_merge(...(require __DIR__ . '/../src/Game/data/trailers/krone.dryliner.php')['configs']['krone_dry15']);
[$body15] = array_values(preg_grep('~^body/~', $stock15));
[$chassis15] = array_values(preg_grep('~^chassis/~', $stock15));
check($swap($body15, $chassis15)['chassis'] === $chassis15 && $swap($body15, $chassis15)['body'] === $body15 && $swap($body15)['body'] !== $body15, 'remolque: un chasis largo solo va con su caja');
$own = $save->get('pl', 'trucks')[0];
(new OwnedGarages($save))->apply(['madrid' => 3]);
check($save->get('garage.madrid', 'status') === '2' && $save->get('garage.madrid', 'vehicles') === ['null', 'null', 'null'] && $save->get('garage.murcia', 'status') === '6'
    && $save->get('garage.lyon', 'status') === '0' && $save->get('garage.lyon', 'drivers') === '0', 'garajes: los de la web, la sede siempre y los demás fuera');
(new OwnedGarages($save))->apply(['murcia' => 5]);
check($save->get('garage.murcia', 'vehicles') === [$own, 'null', 'null', 'null', 'null'] && $save->get('garage.murcia', 'drivers')[0] === 'yo', 'garajes: al ampliar la sede no se pierde lo de dentro');
foreach (glob(__DIR__ . '/../src/Game/data/trucks/*.php') as $f) {
    $t = new TruckParts(basename($f, '.php'));
    $codes = $t->complete([]);
    check(count($t->units($codes, null)) >= 8 && array_sum($t->axles($codes)) >= 2, 'camión: de serie ' . basename($f, '.php'));
}

echo ($tests - $failures) . "/{$tests} tests OK\n";
exit($failures ? 1 : 0);
