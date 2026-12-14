<?php
declare(strict_types=1);

namespace Ets2Economy\Sii;

/**
 * Cifrado de ficheros SII de ETS2 ("ScsC").
 *
 * Formato: "ScsC" (4) + HMAC (32) + IV (16) + tamaño descomprimido (uint32 LE) + datos AES-256-CBC.
 * Los datos descifrados son zlib. La clave es pública y la misma para todos los jugadores.
 */
final class SiiCrypto
{
    private const MAGIC = 'ScsC';
    private const KEY_HEX = '2a5fcb1791d22fb60245b3d8369ed0b2c27371563fbf1f3c9edf6b11825a5d0a';

    public static function isEncrypted(string $data): bool
    {
        return strncmp($data, self::MAGIC, 4) === 0;
    }

    public static function decrypt(string $data): string
    {
        if (!self::isEncrypted($data)) {
            return $data;
        }
        if (strlen($data) < 56) {
            throw new SiiException('Fichero ScsC truncado');
        }
        $iv = substr($data, 36, 16);
        $size = unpack('V', substr($data, 52, 4))[1];
        $plain = openssl_decrypt(
            substr($data, 56),
            'aes-256-cbc',
            hex2bin(self::KEY_HEX),
            OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
            $iv
        );
        if ($plain === false) {
            throw new SiiException('No se pudo descifrar el fichero');
        }
        $out = @zlib_decode($plain);
        if ($out === false) {
            throw new SiiException('Datos descifrados no válidos (zlib)');
        }
        if (strlen($out) !== $size) {
            throw new SiiException("Tamaño inesperado: {$size} esperado, " . strlen($out) . ' obtenido');
        }
        return $out;
    }

    /** Cifra datos al formato ScsC (útil para tests; el juego también acepta texto plano). */
    public static function encrypt(string $plain): string
    {
        $iv = random_bytes(16);
        $z = zlib_encode($plain, ZLIB_ENCODING_DEFLATE);
        $pad = 16 - (strlen($z) % 16);
        $z .= str_repeat(chr($pad), $pad);
        $key = hex2bin(self::KEY_HEX);
        $ct = openssl_encrypt($z, 'aes-256-cbc', $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $iv);
        $body = $iv . pack('V', strlen($plain)) . $ct;
        return self::MAGIC . hash_hmac('sha256', $body, $key, true) . $body;
    }
}
