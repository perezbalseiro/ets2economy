<?php
declare(strict_types=1);

namespace Ets2Economy\Security;

/**
 * Códigos de un solo uso basados en tiempo (TOTP, RFC 6238), compatibles con Google Authenticator,
 * Microsoft Authenticator, Authy, 1Password, Bitwarden...: HMAC-SHA1, 6 cifras, pasos de 30 s.
 */
final class Totp
{
    public const DIGITS = 6;
    public const PERIOD = 30;
    /** Pasos aceptados antes y después del actual, por si el reloj del móvil va algo desfasado. */
    public const WINDOW = 1;
    private const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Secreto nuevo de 160 bits (el tamaño que recomienda la RFC 4226), en base32. */
    public static function newSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function code(string $secret, int $step): string
    {
        $key = self::base32Decode($secret);
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $o = ord($hash[19]) & 0x0F;
        $bin = ((ord($hash[$o]) & 0x7F) << 24) | (ord($hash[$o + 1]) << 16) | (ord($hash[$o + 2]) << 8) | ord($hash[$o + 3]);
        return str_pad((string) ($bin % 10 ** self::DIGITS), self::DIGITS, '0', STR_PAD_LEFT);
    }

    public static function step(?int $time = null): int
    {
        return intdiv($time ?? time(), self::PERIOD);
    }

    /**
     * Comprueba un código. Devuelve el paso que encaja o null. Para impedir que un código se reutilice,
     * el llamador guarda el paso devuelto y pasa como $lastStep el último aceptado: no vale ninguno igual o anterior.
     */
    public static function verify(string $secret, string $code, ?int $lastStep = null, ?int $time = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (!preg_match('/^\d{' . self::DIGITS . '}$/', $code)) {
            return null;
        }
        $now = self::step($time);
        $match = null;
        // se recorren todos los pasos de la ventana siempre, para no dar pistas por el tiempo de respuesta
        for ($i = -self::WINDOW; $i <= self::WINDOW; $i++) {
            $s = $now + $i;
            if (hash_equals(self::code($secret, $s), $code) && ($lastStep === null || $s > $lastStep)) {
                $match ??= $s;
            }
        }
        return $match;
    }

    /** URI otpauth:// que leen las apps al escanear el QR. */
    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer) . ':' . rawurlencode($account)
            . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer)
            . '&algorithm=SHA1&digits=' . self::DIGITS . '&period=' . self::PERIOD;
    }

    /** Secreto agrupado de 4 en 4 para teclearlo a mano. */
    public static function pretty(string $secret): string
    {
        return trim(chunk_split($secret, 4, ' '));
    }

    public static function base32Encode(string $bin): string
    {
        $bits = '';
        foreach (str_split($bin) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::B32[bindec(str_pad($chunk, 5, '0'))];
        }
        return $out;
    }

    public static function base32Decode(string $b32): string
    {
        $b32 = strtoupper(preg_replace('/[\s=-]/', '', $b32) ?? '');
        $bits = '';
        for ($i = 0, $n = strlen($b32); $i < $n; $i++) {
            $v = strpos(self::B32, $b32[$i]);
            if ($v === false) {
                throw new \InvalidArgumentException('Base32 no válido');
            }
            $bits .= str_pad(decbin($v), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }
}
