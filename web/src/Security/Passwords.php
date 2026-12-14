<?php
declare(strict_types=1);

namespace Ets2Economy\Security;

use Ets2Economy\Domain\GameError;

/**
 * Política de contraseñas (según NIST SP 800-63B): longitud mínima 10, sin reglas de "mayúscula y símbolo",
 * pero se rechazan las contraseñas muy comunes, las triviales, las que contienen el correo o el nombre y las
 * que aparecen en filtraciones conocidas (Have I Been Pwned, por k-anonimato: solo salen 5 caracteres del SHA-1).
 * Se guardan con Argon2id si PHP lo trae; si no, con bcrypt. Al entrar se rehacen las que usen un algoritmo viejo.
 */
final class Passwords
{
    public const MIN = 10;
    /** Límite superior para que nadie bloquee el servidor con contraseñas de megas. */
    public const MAX = 200;

    /** Las más usadas de 10 o más caracteres (las cortas ya las rechaza la longitud). */
    private const COMMON = [
        '1234567890', '0123456789', '12345678910', '123456789a', 'qwertyuiop', '1q2w3e4r5t', '1qaz2wsx3edc',
        'password12', 'password123', 'password1234', 'passw0rd123', 'iloveyou12', 'qwerty1234', 'qwerty12345',
        'abcdefghij', 'abc1234567', 'aaaaaaaaaa', '1111111111', '0000000000', 'contraseña', 'contrasena',
        'contrasena1', 'contrasena123', 'contraseña123', 'micontraseña', 'administrador', 'administrator',
        'eurotruck2', 'eurotrucksimulator', 'eurotrucksimulator2', 'ets2economy', 'scania12345', 'volvofh16',
        'football123', 'princesa123', 'tequiero123', 'barcelona1', 'realmadrid', 'realmadrid1', 'superman123',
        'zaq12wsxcde', 'asdfghjkl1', 'asdfghjklñ', 'zxcvbnm123', 'q1w2e3r4t5', 'a1b2c3d4e5', 'letmein123', 'welcome123',
    ];

    public static function hash(string $password): string
    {
        return password_hash($password, self::algo());
    }

    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, self::algo());
    }

    public static function algo(): string|int|null
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    }

    /**
     * @throws GameError err.password, err.password_long, err.password_weak, err.password_personal, err.password_pwned
     */
    public static function check(string $password, string $email = '', string $name = '', bool $online = true): void
    {
        $len = mb_strlen($password);
        if ($len < self::MIN) {
            throw new GameError('err.password');
        }
        if (strlen($password) > self::MAX) {
            throw new GameError('err.password_long');
        }
        $lower = mb_strtolower($password);
        if (in_array($lower, self::COMMON, true) || count(array_unique(mb_str_split($lower))) < 4 || self::sequential($lower)) {
            throw new GameError('err.password_weak');
        }
        $local = mb_strtolower(explode('@', $email)[0] ?? '');
        $name = mb_strtolower(preg_replace('/\s+/', '', $name) ?? '');
        foreach ([$local, $name] as $personal) {
            if (mb_strlen($personal) >= 4 && str_contains(preg_replace('/\s+/', '', $lower) ?? '', $personal)) {
                throw new GameError('err.password_personal');
            }
        }
        if ($online && self::pwnedCount($password) > 0) {
            throw new GameError('err.password_pwned');
        }
    }

    /** "abcdefghij", "9876543210"... */
    private static function sequential(string $s): bool
    {
        $c = mb_str_split($s);
        $up = $down = true;
        for ($i = 1, $n = count($c); $i < $n; $i++) {
            $d = mb_ord($c[$i]) - mb_ord($c[$i - 1]);
            $up = $up && $d === 1;
            $down = $down && $d === -1;
        }
        return $up || $down;
    }

    /**
     * Veces que la contraseña aparece en filtraciones según api.pwnedpasswords.com. Solo se envían los 5 primeros
     * caracteres del SHA-1 (k-anonimato) y la respuesta lleva relleno. Si el servicio no responde, no bloquea (0).
     */
    public static function pwnedCount(string $password): int
    {
        if (!function_exists('curl_init')) {
            return 0;
        }
        $sha = strtoupper(sha1($password));
        $ch = curl_init('https://api.pwnedpasswords.com/range/' . substr($sha, 0, 5));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 3, CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_HTTPHEADER => ['Add-Padding: true', 'User-Agent: ets2economy-password-check'],
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if (!is_string($body) || $status !== 200) {
            return 0;
        }
        $suffix = substr($sha, 5);
        foreach (preg_split('/\r?\n/', $body) ?: [] as $line) {
            [$s, $n] = explode(':', trim($line)) + [1 => '0'];
            if (hash_equals($suffix, $s)) {
                return (int) $n;
            }
        }
        return 0;
    }
}
