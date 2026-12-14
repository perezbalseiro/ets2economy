<?php
declare(strict_types=1);

namespace Ets2Economy;

/**
 * Conexión a MySQL endurecida:
 * - Sentencias preparadas reales (sin emulación): los datos nunca se mezclan con el SQL.
 * - Sin varias sentencias por llamada: una inyección no podría encadenar "; DROP ...".
 * - utf8mb4 fijado en la conexión (evita trucos de juegos de caracteres).
 * - Errores como excepciones que se registran en el log, nunca se enseñan al visitante.
 * - TLS opcional hacia el servidor MySQL (db.ssl) con verificación del certificado.
 */
final class Db
{
    public static function connect(array $cfg): \PDO
    {
        if (!str_starts_with((string) $cfg['dsn'], 'mysql:')) {
            throw new \RuntimeException('DSN no admitido');
        }
        $opts = [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false,
            \PDO::ATTR_PERSISTENT => false,
            \PDO::ATTR_TIMEOUT => 5,
        ];
        $opts[self::mysqlAttr('MULTI_STATEMENTS')] = false;
        $opts[self::mysqlAttr('INIT_COMMAND')] = 'SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci';
        if (!empty($cfg['ssl'])) {
            $opts[self::mysqlAttr('SSL_CA')] = (string) ($cfg['ssl_ca'] ?? '') ?: self::systemCa();
            $opts[self::mysqlAttr('SSL_VERIFY_SERVER_CERT')] = true;
        }
        return new \PDO($cfg['dsn'], $cfg['user'] ?? null, $cfg['password'] ?? null, $opts);
    }

    /** PHP 8.4+ trae Pdo\Mysql::ATTR_*; las constantes PDO::MYSQL_ATTR_* quedan obsoletas en 8.5. */
    private static function mysqlAttr(string $name): int
    {
        $new = 'Pdo\\Mysql::ATTR_' . $name;
        return defined($new) ? constant($new) : constant('PDO::MYSQL_ATTR_' . $name);
    }

    private static function systemCa(): string
    {
        foreach (['/etc/ssl/certs/ca-certificates.crt', '/etc/pki/tls/certs/ca-bundle.crt', '/etc/ssl/cert.pem'] as $f) {
            if (is_readable($f)) {
                return $f;
            }
        }
        return (string) ini_get('openssl.cafile');
    }
}
