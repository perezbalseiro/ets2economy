<?php
declare(strict_types=1);

namespace Ets2Economy\Security;

/**
 * Correos de la cuenta (verificación, recuperar la contraseña, avisos de seguridad) con mail() del hosting.
 * mail_mode 'log' (desarrollo y tests) no envía nada: deja el correo en el registro de errores de PHP.
 */
final class Mailer
{
    /** @var list<array{to:string,subject:string,body:string}> correos "enviados" en modo log, para los tests */
    public static array $sent = [];

    public function __construct(private readonly array $cfg)
    {
    }

    public function send(string $to, string $subject, string $body): bool
    {
        // el destinatario sale siempre de la base de datos y está validado, pero se vuelve a comprobar:
        // nada de saltos de línea que permitan inyectar cabeceras
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $to . $subject)) {
            return false;
        }
        if (($this->cfg['mail_mode'] ?? 'mail') === 'log') {
            self::$sent[] = ['to' => $to, 'subject' => $subject, 'body' => $body];
            if (PHP_SAPI !== 'cli') {
                error_log("[mail] {$to} | {$subject}\n{$body}");
            }
            return true;
        }
        $from = (string) ($this->cfg['mail_from'] ?? 'no-reply@ets2economy.perezbalseiro.com');
        $headers = [
            'From' => 'ETS2 Economy <' . $from . '>',
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => '8bit',
            'Auto-Submitted' => 'auto-generated',
            'X-Auto-Response-Suppress' => 'All',
        ];
        return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers, '-f' . $from);
    }
}
