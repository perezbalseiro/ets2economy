<?php
declare(strict_types=1);

// Tests sin dependencias: php web/tests/run.php
require __DIR__ . '/../src/autoload.php';

use Ets2Economy\Game\SaveState;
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
check(VehicleMarket::dealerOffer($nv, 400000) > 0.40 * $nv && VehicleMarket::dealerOffer($nv, 400000) < 0.50 * $nv, 'mercado: 400.000 km ≈ 44 %');
check(VehicleMarket::dealerOffer($nv, 9000000) === (int) floor($nv * VehicleMarket::RESIDUAL_MIN), 'mercado: suelo de valor residual');
check(VehicleMarket::dealerOffer($nv, 300000, 0.4) < VehicleMarket::dealerOffer($nv, 300000), 'mercado: el desgaste baja la oferta');
check(VehicleMarket::dealerPrice($nv, 300000) > VehicleMarket::dealerOffer($nv, 300000), 'mercado: el concesionario revende con margen');
check(VehicleMarket::dealerPrice($nv, 0) <= 0.95 * $nv, 'mercado: un usado nunca cuesta más del 95 % del nuevo');
check(App::cents('45.000') === 4500000 && App::cents('45000,50') === 4500050 && App::cents('1.250,5 €') === 125050 && App::cents('1.250,5 v€') === 125050 && App::cents('v€45') === 4500 && App::cents('abc') === 0,
    'mercado: importes escritos por el jugador');

echo ($tests - $failures) . "/{$tests} tests OK\n";
exit($failures ? 1 : 0);
