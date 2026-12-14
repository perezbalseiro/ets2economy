<?php
declare(strict_types=1);

namespace Ets2Economy\Web;

/**
 * Sesión PHP endurecida, token CSRF y mensajes flash.
 * - Cookie __Host- (solo HTTPS, sin dominio, ruta /), HttpOnly y SameSite=Lax; nunca el id en la URL.
 * - Id nuevo al entrar y al salir (evita la fijación de sesión).
 * - Caduca tras IDLE segundos sin actividad y, en todo caso, a los MAX_AGE segundos de entrar.
 * - Guarda la "época" de la cuenta: al cambiar la contraseña o cerrar todas las sesiones se invalidan las demás.
 * - La verificación en dos pasos pendiente vive aquí unos minutos, sin dar acceso todavía.
 */
final class Session
{
    public const IDLE = 8 * 3600;
    public const MAX_AGE = 7 * 86400;
    public const PENDING_2FA_TTL = 300;

    public static function start(bool $https): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.gc_maxlifetime', (string) self::IDLE);
        session_name($https ? '__Host-ets2e' : 'ets2e');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
        session_start();
        $now = time();
        if (isset($_SESSION['uid']) && ($now - ($_SESSION['seen'] ?? 0) > self::IDLE || $now - ($_SESSION['since'] ?? 0) > self::MAX_AGE)) {
            self::logout();
            self::flash('info', 'flash.session_expired');
        }
        $_SESSION['seen'] = $now;
    }

    public static function userId(): ?int
    {
        return isset($_SESSION['uid']) ? (int) $_SESSION['uid'] : null;
    }

    public static function epoch(): int
    {
        return (int) ($_SESSION['epoch'] ?? 0);
    }

    public static function setEpoch(int $epoch): void
    {
        $_SESSION['epoch'] = $epoch;
    }

    public static function login(int $userId, int $epoch = 0): void
    {
        session_regenerate_id(true);
        unset($_SESSION['2fa'], $_SESSION['csrf'], $_SESSION['totp_setup'], $_SESSION['recovery_codes']);
        $_SESSION['uid'] = $userId;
        $_SESSION['epoch'] = $epoch;
        $_SESSION['since'] = $_SESSION['seen'] = time();
    }

    public static function logout(): void
    {
        $flash = $_SESSION['flash'] ?? null;
        $_SESSION = [];
        session_regenerate_id(true);
        if ($flash) {
            $_SESSION['flash'] = $flash;
        }
    }

    /** Contraseña correcta pero falta el código: se recuerda quién es durante unos minutos, sin entrar. */
    public static function startPending2fa(int $userId): void
    {
        session_regenerate_id(true);
        $_SESSION['2fa'] = ['uid' => $userId, 'at' => time(), 'tries' => 0];
    }

    public static function pending2fa(): ?int
    {
        $p = $_SESSION['2fa'] ?? null;
        if (!$p || time() - $p['at'] > self::PENDING_2FA_TTL || $p['tries'] >= 5) {
            unset($_SESSION['2fa']);
            return null;
        }
        return (int) $p['uid'];
    }

    public static function failPending2fa(): void
    {
        if (isset($_SESSION['2fa'])) {
            $_SESSION['2fa']['tries']++;
        }
    }

    public static function clearPending2fa(): void
    {
        unset($_SESSION['2fa']);
    }

    public static function csrf(): string
    {
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function checkCsrf(?string $token): bool
    {
        return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
    }

    public static function flash(string $type, string $key, array $params = []): void
    {
        $_SESSION['flash'][] = [$type, $key, $params];
    }

    /** @return list<array{0:string,1:string,2:array}> */
    public static function takeFlash(): array
    {
        $f = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $f;
    }

    /** Valores del último formulario enviado con error, para no perderlos (nunca contraseñas ni códigos). */
    public static function keepOld(array $data): void
    {
        unset($data['password'], $data['current'], $data['new'], $data['repeat'], $data['_csrf'], $data['code'], $data['token']);
        $_SESSION['old'] = $data;
    }

    public static function takeOld(): array
    {
        $o = $_SESSION['old'] ?? [];
        unset($_SESSION['old']);
        return $o;
    }
}
