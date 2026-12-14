<?php
declare(strict_types=1);

namespace Ets2Economy\Security;

use Ets2Economy\Domain\GameError;

/**
 * Autenticación y seguridad de las cuentas: comprobar la contraseña, límites de intentos (por IP y por cuenta),
 * verificación en dos pasos (TOTP + códigos de recuperación), enlaces por correo (recuperar la contraseña y
 * verificar el correo), cierre de todas las sesiones y registro de actividad. Lo usan la web y la API.
 */
final class Auth
{
    /** Límites: [intentos, minutos]. Los fallos por cuenta cuentan también los códigos 2FA erróneos. */
    public const LIMITS = [
        'login_ip'       => [20, 15],
        'login_account'  => [5, 15],
        'register_ip'    => [5, 60],
        'reset_ip'       => [5, 60],
        'reset_account'  => [3, 60],
        'verify_account' => [3, 60],
    ];
    public const RECOVERY_CODES = 10;
    public const RESET_TTL_MIN = 60;
    public const VERIFY_TTL_MIN = 60 * 48;
    public const ISSUER = 'ETS2 Economy';

    /** Hash bcrypt/argon de una contraseña al azar, para gastar lo mismo cuando el correo no existe. */
    private static ?string $dummyHash = null;
    private ?SecretBox $box = null;

    public function __construct(
        private readonly \PDO $db,
        private readonly array $cfg,
        private readonly string $ip = '',
        private readonly string $userAgent = '',
    ) {
    }

    public static function fromGlobals(\PDO $db, array $cfg): self
    {
        // Solo REMOTE_ADDR: X-Forwarded-For lo puede falsear cualquiera para saltarse los límites.
        return new self($db, $cfg, (string) ($_SERVER['REMOTE_ADDR'] ?? ''), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    }

    public function box(): SecretBox
    {
        return $this->box ??= new SecretBox((string) ($this->cfg['app_key'] ?? ''), 'accounts');
    }

    private function ipHash(): string
    {
        return $this->box()->mac('ip|' . $this->ip);
    }

    private function subjectHash(string $subject): string
    {
        return $this->box()->mac('subject|' . mb_strtolower(trim($subject)));
    }

    // ------------------------------------------------------------------ límites de intentos

    /** Lanza err.too_many si la IP o la cuenta han superado el límite de fallos de ese tipo. */
    public function throttle(string $kind, ?string $subject = null): void
    {
        $ipLimit = self::LIMITS[$kind . '_ip'] ?? null;
        if ($ipLimit && $this->failures($kind, 'ip_hash', $this->ipHash(), $ipLimit[1], $kind !== 'login') >= $ipLimit[0]) {
            throw new GameError('err.too_many');
        }
        $accLimit = self::LIMITS[$kind . '_account'] ?? null;
        if ($subject !== null && $accLimit
            && $this->failures($kind, 'subject_hash', $this->subjectHash($subject), $accLimit[1], $kind !== 'login') >= $accLimit[0]) {
            throw new GameError('err.too_many');
        }
    }

    /** $all = true cuenta todos los intentos (registro, envíos de correo), no solo los fallidos. */
    private function failures(string $kind, string $col, string $hash, int $minutes, bool $all): int
    {
        $q = $this->db->prepare(
            "SELECT COUNT(*) FROM login_attempts WHERE kind = ? AND {$col} = ? AND created_at > NOW() - INTERVAL {$minutes} MINUTE"
            . ($all ? '' : ' AND success = 0')
        );
        $q->execute([$kind, $hash]);
        return (int) $q->fetchColumn();
    }

    public function record(string $kind, ?string $subject, bool $success): void
    {
        $this->db->prepare('INSERT INTO login_attempts (ip_hash, kind, subject_hash, success) VALUES (?, ?, ?, ?)')
            ->execute([$this->ipHash(), $kind, $subject === null ? null : $this->subjectHash($subject), $success ? 1 : 0]);
        if (random_int(1, 50) === 1) {
            $this->db->exec('DELETE FROM login_attempts WHERE created_at < NOW() - INTERVAL 2 DAY');
            $this->db->exec('DELETE FROM user_tokens WHERE expires_at < NOW() - INTERVAL 7 DAY');
            $this->db->exec('DELETE FROM security_events WHERE created_at < NOW() - INTERVAL 180 DAY');
        }
    }

    // ------------------------------------------------------------------ contraseña

    /**
     * Comprueba correo y contraseña. Mismo mensaje y mismo tiempo de respuesta exista o no la cuenta,
     * para no revelar qué correos están registrados.
     * @return array fila de users
     * @throws GameError err.login | err.too_many
     */
    public function checkPassword(string $email, string $password): array
    {
        $email = mb_strtolower(trim($email));
        $this->throttle('login', $email);
        $q = $this->db->prepare('SELECT * FROM users WHERE email = ? AND deleted_at IS NULL');
        $q->execute([$email]);
        $u = $q->fetch() ?: null;
        $ok = strlen($password) <= Passwords::MAX
            && password_verify($password, $u['password_hash'] ?? (self::$dummyHash ??= Passwords::hash(bin2hex(random_bytes(16)))));
        if (!$u || !$ok) {
            $this->record('login', $email, false);
            if ($u) {
                $this->event((int) $u['id'], 'login_failed');
            }
            throw new GameError('err.login');
        }
        if (Passwords::needsRehash($u['password_hash'])) {
            $this->db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([Passwords::hash($password), $u['id']]);
        }
        return $u;
    }

    /** Entrada completada (tras la contraseña y, si la tiene activada, la verificación en dos pasos). */
    public function loginSucceeded(array $user, string $how = 'login'): void
    {
        $this->record('login', $user['email'], true);
        $this->event((int) $user['id'], $how);
    }

    public function user(int $userId): array
    {
        $q = $this->db->prepare('SELECT * FROM users WHERE id = ? AND deleted_at IS NULL');
        $q->execute([$userId]);
        return $q->fetch() ?: throw new GameError('err.login');
    }

    /** Pide la contraseña actual para acciones delicadas. */
    public function requirePassword(array $user, string $password): void
    {
        $this->throttle('login', $user['email']);
        if (strlen($password) > Passwords::MAX || !password_verify($password, $user['password_hash'])) {
            $this->record('login', $user['email'], false);
            throw new GameError('err.password_current');
        }
    }

    public function sessionEpoch(int $userId): ?int
    {
        $q = $this->db->prepare('SELECT session_epoch FROM users WHERE id = ? AND deleted_at IS NULL');
        $q->execute([$userId]);
        $v = $q->fetchColumn();
        return $v === false ? null : (int) $v;
    }

    /** Cierra todas las sesiones de la cuenta (las demás pestañas y dispositivos). Devuelve la época nueva. */
    public function bumpEpoch(int $userId): int
    {
        $this->db->prepare('UPDATE users SET session_epoch = session_epoch + 1 WHERE id = ?')->execute([$userId]);
        return (int) $this->sessionEpoch($userId);
    }

    /** Tras cambiar la contraseña: se cierran las demás sesiones y se avisa por correo. */
    public function passwordChanged(array $user, string $lang): int
    {
        $this->db->prepare('UPDATE users SET password_changed_at = NOW() WHERE id = ?')->execute([$user['id']]);
        $this->event((int) $user['id'], 'password_changed');
        $this->notify($user, 'password_changed', $lang);
        return $this->bumpEpoch((int) $user['id']);
    }

    // ------------------------------------------------------------------ verificación en dos pasos

    public static function hasTotp(array $user): bool
    {
        return !empty($user['totp_enabled_at']) && !empty($user['totp_secret']);
    }

    /**
     * Comprueba un código de la app o, si no lo es, un código de recuperación (que se gasta).
     * Cuenta como fallo de entrada de la cuenta: el mismo límite de 5 fallos cada 15 minutos.
     */
    public function verifySecondFactor(array $user, string $code): bool
    {
        $this->throttle('login', $user['email']);
        $code = trim($code);
        $ok = false;
        if (preg_match('/^\d[\d\s]{5,8}$/', $code)) {
            $secret = $this->box()->decrypt($user['totp_secret']);
            $step = Totp::verify($secret, $code, $user['totp_last_step'] === null ? null : (int) $user['totp_last_step']);
            if ($step !== null) {
                // guardado condicional: si dos peticiones llegan a la vez con el mismo código, solo gana una
                $u = $this->db->prepare('UPDATE users SET totp_last_step = ? WHERE id = ? AND (totp_last_step IS NULL OR totp_last_step < ?)');
                $u->execute([$step, $user['id'], $step]);
                $ok = $u->rowCount() === 1;
            }
        } elseif (($norm = self::normalizeRecovery($code)) !== null) {
            $u = $this->db->prepare('UPDATE user_recovery_codes SET used_at = NOW() WHERE user_id = ? AND code_hash = ? AND used_at IS NULL');
            $u->execute([$user['id'], $this->box()->mac('recovery|' . $norm)]);
            if ($ok = $u->rowCount() === 1) {
                $this->event((int) $user['id'], 'recovery_code_used');
                $this->notify($user, 'recovery_code_used', (string) $user['locale']);
            }
        }
        if (!$ok) {
            $this->record('login', $user['email'], false);
            $this->event((int) $user['id'], '2fa_failed');
        }
        return $ok;
    }

    /** Paso 2 de activar: comprueba el primer código con el secreto aún sin guardar y lo guarda cifrado. */
    public function enableTotp(array $user, string $secret, string $code, string $password): array
    {
        $this->throttle('login', $user['email']);
        $this->requirePassword($user, $password);
        if (self::hasTotp($user)) {
            throw new GameError('err.2fa_already');
        }
        $step = Totp::verify($secret, $code);
        if ($step === null) {
            $this->record('login', $user['email'], false);
            throw new GameError('err.2fa_code');
        }
        $this->db->prepare('UPDATE users SET totp_secret = ?, totp_enabled_at = NOW(), totp_last_step = ? WHERE id = ?')
            ->execute([$this->box()->encrypt($secret), $step, $user['id']]);
        $codes = $this->newRecoveryCodes((int) $user['id']);
        $this->event((int) $user['id'], '2fa_enabled');
        $this->notify($user, '2fa_enabled', (string) $user['locale']);
        $this->bumpEpoch((int) $user['id']);
        return $codes;
    }

    public function disableTotp(array $user, string $password, string $code): void
    {
        $this->requirePassword($user, $password);
        if (!self::hasTotp($user) || !$this->verifySecondFactor($user, $code)) {
            throw new GameError('err.2fa_code');
        }
        $this->db->prepare('UPDATE users SET totp_secret = NULL, totp_enabled_at = NULL, totp_last_step = NULL WHERE id = ?')
            ->execute([$user['id']]);
        $this->db->prepare('DELETE FROM user_recovery_codes WHERE user_id = ?')->execute([$user['id']]);
        $this->event((int) $user['id'], '2fa_disabled');
        $this->notify($user, '2fa_disabled', (string) $user['locale']);
    }

    public function regenerateRecoveryCodes(array $user, string $password, string $code): array
    {
        $this->requirePassword($user, $password);
        if (!self::hasTotp($user) || !$this->verifySecondFactor($user, $code)) {
            throw new GameError('err.2fa_code');
        }
        $codes = $this->newRecoveryCodes((int) $user['id']);
        $this->event((int) $user['id'], 'recovery_regenerated');
        return $codes;
    }

    public function recoveryCodesLeft(int $userId): int
    {
        $q = $this->db->prepare('SELECT COUNT(*) FROM user_recovery_codes WHERE user_id = ? AND used_at IS NULL');
        $q->execute([$userId]);
        return (int) $q->fetchColumn();
    }

    /** 10 códigos tipo "k7m2-9qxp-c4tr" (60 bits cada uno); se enseñan una sola vez. */
    private function newRecoveryCodes(int $userId): array
    {
        $alphabet = '23456789abcdefghjkmnpqrstuvwxyz'; // sin 0/o, 1/l/i
        $codes = [];
        $this->db->prepare('DELETE FROM user_recovery_codes WHERE user_id = ?')->execute([$userId]);
        $ins = $this->db->prepare('INSERT INTO user_recovery_codes (user_id, code_hash) VALUES (?, ?)');
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $c = '';
            for ($j = 0; $j < 12; $j++) {
                $c .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $codes[] = implode('-', str_split($c, 4));
            $ins->execute([$userId, $this->box()->mac('recovery|' . $c)]);
        }
        return $codes;
    }

    public static function normalizeRecovery(string $code): ?string
    {
        $c = strtolower(preg_replace('/[\s-]/', '', $code) ?? '');
        return preg_match('/^[2-9a-z]{12}$/', $c) ? $c : null;
    }

    // ------------------------------------------------------------------ enlaces por correo

    /** Crea un token de un solo uso (se guarda su HMAC) y anula los anteriores del mismo tipo. */
    private function newToken(int $userId, string $purpose, string $email, int $ttlMin): string
    {
        $this->db->prepare('UPDATE user_tokens SET used_at = NOW() WHERE user_id = ? AND purpose = ? AND used_at IS NULL')
            ->execute([$userId, $purpose]);
        $token = bin2hex(random_bytes(32));
        $this->db->prepare(
            "INSERT INTO user_tokens (user_id, purpose, token_hash, email, expires_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL {$ttlMin} MINUTE)"
        )->execute([$userId, $purpose, $this->box()->mac('token|' . $token), $email]);
        return $token;
    }

    /** Fila del token si es válido, sin gastarlo. */
    public function peekToken(string $purpose, string $token): ?array
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return null;
        }
        $q = $this->db->prepare(
            'SELECT t.*, u.email AS current_email FROM user_tokens t JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = ? AND t.purpose = ? AND t.used_at IS NULL AND t.expires_at > NOW() AND u.deleted_at IS NULL'
        );
        $q->execute([$this->box()->mac('token|' . $token), $purpose]);
        return $q->fetch() ?: null;
    }

    /** Gasta el token de forma atómica: si dos peticiones lo usan a la vez, solo una lo consigue. */
    private function consumeToken(string $purpose, string $token): ?array
    {
        $row = $this->peekToken($purpose, $token);
        if (!$row) {
            return null;
        }
        $u = $this->db->prepare('UPDATE user_tokens SET used_at = NOW() WHERE id = ? AND used_at IS NULL');
        $u->execute([$row['id']]);
        return $u->rowCount() === 1 ? $row : null;
    }

    /**
     * "He olvidado mi contraseña". Responde igual exista o no el correo (no revela cuentas).
     * El enlace caduca en una hora, sirve una vez y no entra en la cuenta: si tiene 2FA, se sigue pidiendo.
     */
    public function requestPasswordReset(string $email, string $lang, string $baseUrl, callable $resetUrl): void
    {
        $email = mb_strtolower(trim($email));
        $this->throttle('reset', $email);
        $this->record('reset', $email, true);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $q = $this->db->prepare('SELECT * FROM users WHERE email = ? AND deleted_at IS NULL');
        $q->execute([$email]);
        if (!$u = $q->fetch()) {
            return;
        }
        $token = $this->newToken((int) $u['id'], 'reset', $u['email'], self::RESET_TTL_MIN);
        $this->event((int) $u['id'], 'reset_requested');
        $this->mail($u['email'], $lang, 'reset', ['url' => rtrim($baseUrl, '/') . $resetUrl($token), 'name' => $u['display_name']]);
    }

    public function resetPassword(string $token, string $new, string $repeat, string $lang): array
    {
        $row = $this->peekToken('reset', $token) ?? throw new GameError('err.token');
        $user = $this->user((int) $row['user_id']);
        if ($user['email'] !== $row['email']) {
            throw new GameError('err.token'); // el correo cambió desde que se pidió
        }
        Passwords::check($new, $user['email'], $user['display_name'], !empty($this->cfg['pwned_check']));
        if ($new !== $repeat) {
            throw new GameError('err.password_repeat');
        }
        if (!$this->consumeToken('reset', $token)) {
            throw new GameError('err.token');
        }
        $this->db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([Passwords::hash($new), $user['id']]);
        // quien recibió el enlace demuestra tener el correo
        $this->db->prepare('UPDATE users SET email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?')->execute([$user['id']]);
        $this->event((int) $user['id'], 'password_reset');
        $this->passwordChanged($user, $lang);
        return $user;
    }

    /** Envía el enlace para confirmar el correo (al registrarse, al cambiarlo o a petición). */
    public function sendVerification(array $user, string $lang, string $baseUrl, callable $verifyUrl, bool $throttle = true): void
    {
        if ($throttle) {
            $this->throttle('verify', (string) $user['id']);
            $this->record('verify', (string) $user['id'], true);
        }
        $token = $this->newToken((int) $user['id'], 'verify', $user['email'], self::VERIFY_TTL_MIN);
        $this->mail($user['email'], $lang, 'verify', ['url' => rtrim($baseUrl, '/') . $verifyUrl($token), 'name' => $user['display_name']]);
    }

    public function verifyEmail(string $token): ?int
    {
        $row = $this->consumeToken('verify', $token);
        if (!$row || $row['email'] !== $row['current_email']) {
            return null;
        }
        $this->db->prepare('UPDATE users SET email_verified_at = NOW() WHERE id = ?')->execute([$row['user_id']]);
        $this->event((int) $row['user_id'], 'email_verified');
        return (int) $row['user_id'];
    }

    /** Tras cambiar el correo: queda sin verificar, se avisa a la dirección antigua y se manda el enlace a la nueva. */
    public function emailChanged(array $before, string $lang, string $baseUrl, callable $verifyUrl): void
    {
        $this->db->prepare('UPDATE users SET email_verified_at = NULL WHERE id = ?')->execute([$before['id']]);
        $this->db->prepare("UPDATE user_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL")->execute([$before['id']]);
        $this->event((int) $before['id'], 'email_changed');
        $this->notify($before, 'email_changed', $lang);
        $this->sendVerification($this->user((int) $before['id']), $lang, $baseUrl, $verifyUrl, false);
    }

    // ------------------------------------------------------------------ actividad y avisos

    public function event(int $userId, string $event): void
    {
        $this->db->prepare('INSERT INTO security_events (user_id, event, ip_hash, user_agent) VALUES (?, ?, ?, ?)')
            ->execute([$userId, $event, $this->ipHash(), mb_substr(self::browser($this->userAgent), 0, 160)]);
    }

    public function recentEvents(int $userId, int $limit = 15): array
    {
        $q = $this->db->prepare("SELECT event, ip_hash, user_agent, created_at FROM security_events WHERE user_id = ? ORDER BY id DESC LIMIT {$limit}");
        $q->execute([$userId]);
        $mine = $this->ipHash();
        return array_map(static fn ($r) => $r + ['this_ip' => hash_equals($mine, (string) $r['ip_hash'])], $q->fetchAll());
    }

    /** Navegador y sistema en pocas palabras ("Firefox · Windows"), no el user-agent entero. */
    public static function browser(string $ua): string
    {
        $b = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') => 'Opera',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            str_contains($ua, 'curl') || str_contains($ua, 'ets2economy') => 'API',
            default => '?',
        };
        $os = match (true) {
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => '',
        };
        return $os ? "{$b} · {$os}" : $b;
    }

    private function notify(array $user, string $what, string $lang): void
    {
        $this->mail($user['email'], $lang, 'notice', ['what' => $what, 'name' => $user['display_name']]);
    }

    private function mail(string $to, string $lang, string $template, array $vars): void
    {
        $i18n = new \Ets2Economy\Web\I18n(in_array($lang, ['es', 'en'], true) ? $lang : 'es');
        if ($template === 'notice') {
            $subject = $i18n->t('mail.notice_subject');
            $body = $i18n->t('mail.notice_body', ['name' => $vars['name'], 'what' => $i18n->t('mail.what.' . $vars['what'])]);
        } else {
            $subject = $i18n->t('mail.' . $template . '_subject');
            $body = $i18n->t('mail.' . $template . '_body', $vars);
        }
        (new Mailer($this->cfg))->send($to, $subject, $body . "\n\n— ETS2 Economy\n" . ($this->cfg['base_url'] ?? ''));
    }
}
