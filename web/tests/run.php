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

echo ($tests - $failures) . "/{$tests} tests OK\n";
exit($failures ? 1 : 0);
