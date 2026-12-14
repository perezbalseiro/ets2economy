<?php
declare(strict_types=1);

namespace Ets2Economy\Security;

/**
 * Cifrado autenticado (AES-256-GCM) de datos sensibles guardados en la base de datos, como el secreto de la
 * verificación en dos pasos. La clave sale de app_key (secreto APP_KEY del despliegue), que nunca está en la
 * base de datos: quien robe una copia de la base de datos no puede generar códigos.
 */
final class SecretBox
{
    private const VERSION = 'v1';
    private string $key;

    public function __construct(string $appKey, string $purpose)
    {
        if (strlen($appKey) < 32) {
            throw new \RuntimeException('Falta app_key en config.php (mínimo 32 caracteres)');
        }
        $this->key = hash_hkdf('sha256', $appKey, 32, 'ets2e:' . $purpose);
    }

    public function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($plain, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $iv, $tag, self::VERSION);
        if ($ct === false) {
            throw new \RuntimeException('No se pudo cifrar');
        }
        return self::VERSION . ':' . base64_encode($iv . $tag . $ct);
    }

    public function decrypt(string $box): string
    {
        [$v, $b64] = explode(':', $box, 2) + [1 => ''];
        $raw = base64_decode($b64, true);
        if ($v !== self::VERSION || $raw === false || strlen($raw) < 28) {
            throw new \RuntimeException('Dato cifrado no válido');
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $v);
        if ($plain === false) {
            throw new \RuntimeException('Dato cifrado manipulado o clave distinta');
        }
        return $plain;
    }

    /** Huella con clave (HMAC) para guardar valores de alta entropía, como tokens o códigos de recuperación. */
    public function mac(string $value): string
    {
        return hash_hmac('sha256', $value, $this->key);
    }
}
