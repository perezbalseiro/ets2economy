<?php
declare(strict_types=1);

// Uso: php bin/sii2txt.php entrada.sii salida.txt
// Descifra (ScsC) y convierte binario (BSII) a texto SiiNunit.

require __DIR__ . '/../src/autoload.php';

use Ets2Economy\Sii\BsiiDecoder;
use Ets2Economy\Sii\SiiCrypto;

if ($argc !== 3) {
    fwrite(STDERR, "Uso: php sii2txt.php entrada.sii salida.txt\n");
    exit(1);
}
$data = SiiCrypto::decrypt((string) file_get_contents($argv[1]));
if (BsiiDecoder::isBinary($data)) {
    $data = (new BsiiDecoder())->toText($data);
}
file_put_contents($argv[2], $data);
echo 'OK: ' . strlen($data) . " bytes\n";
