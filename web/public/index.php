<?php
declare(strict_types=1);

// Servidor de desarrollo de PHP: servir tal cual los ficheros estáticos
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

// Los errores van al registro del servidor, nunca a la página (no se filtran rutas, SQL ni datos).
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require __DIR__ . '/../src/autoload.php';

use Ets2Economy\Db;
use Ets2Economy\Http\Api;

$cfgFile = __DIR__ . '/../config/config.php';
$cfg = require (is_file($cfgFile) ? $cfgFile : __DIR__ . '/../config/config.example.php');

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (!str_starts_with($path, '/api/')) {
    // Web pública (SEO) y panel del jugador, en /es/ y /en/
    try {
        (new \Ets2Economy\Web\App(static fn () => Db::connect($cfg['db']), $cfg))
            ->handle($_SERVER['REQUEST_METHOD'] ?? 'GET', $path, $_SERVER);
    } catch (\Throwable $e) {
        error_log((string) $e);
        if (!headers_sent()) {
            http_response_code(503);
            header('Content-Type: text/html; charset=utf-8');
            header('Retry-After: 120');
        }
        echo '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="robots" content="noindex"><title>ETS2 Economy</title>'
            . '<p style="font-family:system-ui;padding:2rem">Servicio no disponible temporalmente. / Service temporarily unavailable.</p></html>';
    }
    return;
}

\Ets2Economy\Security\Headers::send(
    ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
    true
);
$headers = array_change_key_case(function_exists('getallheaders') ? getallheaders() : [], CASE_LOWER);
if (!isset($headers['authorization']) && isset($_SERVER['HTTP_AUTHORIZATION'])) {
    $headers['authorization'] = $_SERVER['HTTP_AUTHORIZATION'];
}

try {
    $api = new Api(Db::connect($cfg['db']), $cfg);
    $result = $api->handle($_SERVER['REQUEST_METHOD'] ?? 'GET', $path, $headers, (string) file_get_contents('php://input'));
} catch (\Throwable $e) {
    error_log((string) $e);
    $result = [500, ['error' => 'Error interno']];
}

[$status, $body] = $result;
http_response_code($status);
if (is_string($body)) {
    header('Content-Type: ' . ($result[2] ?? 'text/plain; charset=utf-8'));
    if (str_contains($headers['accept-encoding'] ?? '', 'gzip')) {
        header('Content-Encoding: gzip');
        header('Vary: Accept-Encoding');
        $body = (string) gzencode($body, 6);
    }
    echo $body;
} else {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
}
