<?php
declare(strict_types=1);

namespace Ets2Economy\Security;

/**
 * Cabeceras de seguridad de todas las respuestas. Se envían desde PHP (además de .htaccess) para no depender de
 * que el hosting tenga mod_headers activo.
 */
final class Headers
{
    /** Política de contenido: solo recursos propios; sin scripts en línea, sin marcos, formularios solo a la propia web. */
    public const CSP = "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; "
        . "font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'";

    public static function send(bool $https, bool $api = false): void
    {
        if (headers_sent()) {
            return;
        }
        header_remove('X-Powered-By');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Cross-Origin-Resource-Policy: same-origin');
        header('Content-Security-Policy: ' . ($api ? "default-src 'none'; frame-ancestors 'none'" : self::CSP . ($https ? '; upgrade-insecure-requests' : '')));
        if ($https) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
        if ($api) {
            header('Cache-Control: no-store');
        }
    }

    /** Páginas con datos de la cuenta o enlaces con token: ni caché ni Referer hacia fuera. */
    public static function private(): void
    {
        if (!headers_sent()) {
            header('Cache-Control: no-store');
            header('Referrer-Policy: no-referrer');
        }
    }
}
