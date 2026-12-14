<?php
declare(strict_types=1);

// Servidor de desarrollo de PHP: servir tal cual los ficheros estáticos
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

require __DIR__ . '/../src/autoload.php';

use Ets2Economy\Db;
use Ets2Economy\Http\Api;

$cfgFile = __DIR__ . '/../config/config.php';
$cfg = require (is_file($cfgFile) ? $cfgFile : __DIR__ . '/../config/config.example.php');

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (!str_starts_with($path, '/api/')) {
    // Fase 0: solo la portada. El resto de páginas públicas (SEO) llegará en la fase 1.
    header('Content-Type: text/html; charset=utf-8');
    if ($path !== '/') {
        http_response_code(404);
        echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><title>No encontrado</title>'
            . '<meta name="robots" content="noindex"></head><body><p>Página no encontrada. <a href="/">Volver</a></p></body></html>';
        return;
    }
    require __DIR__ . '/../templates/home.php';
    return;
}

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
    echo $body;
} else {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
}
