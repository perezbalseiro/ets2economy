<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

use Ets2Economy\Security\Passwords;

/**
 * Datos de la cuenta del usuario: perfil, correo, contraseña, foto o logo y baja.
 * Los cambios de correo y contraseña y la baja piden la contraseña actual.
 */
final class Accounts
{
    public const AVATAR_MAX_BYTES = 2 * 1024 * 1024;
    public const AVATAR_PX = 256;

    public function __construct(private readonly \PDO $db, private readonly string $avatarDir)
    {
    }

    /** Carpeta de perfiles de ETS2 en el PC del jugador (la usa el tracker). Vacía = sin indicar. */
    public function setGameProfilePath(int $userId, string $path): void
    {
        $path = trim($path);
        if ($path !== '' && (mb_strlen($path) > 400 || preg_match('/[\x00-\x1F\x7F<>"|?*]/', $path) || !preg_match('#[\\\\/]#', $path))) {
            throw new GameError('err.game_path');
        }
        $this->db->prepare('UPDATE users SET game_profile_path = ? WHERE id = ?')->execute([$path === '' ? null : $path, $userId]);
    }

    public function updateProfile(int $userId, string $name, string $email, string $locale, string $password): void
    {
        $user = $this->user($userId);
        $name = trim($name);
        $email = filter_var(trim($email), FILTER_VALIDATE_EMAIL);
        if (!preg_match('/^[\p{L}\p{N} _.-]{3,40}$/u', $name)) {
            throw new GameError('err.name');
        }
        if (!$email) {
            throw new GameError('err.email');
        }
        $email = strtolower($email);
        if ($email !== $user['email'] && !password_verify($password, $user['password_hash'])) {
            throw new GameError('err.password_current');
        }
        try {
            $this->db->prepare('UPDATE users SET display_name = ?, email = ?, locale = ? WHERE id = ?')
                ->execute([$name, $email, $locale === 'en' ? 'en' : 'es', $userId]);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new GameError('err.duplicate');
            }
            throw $e;
        }
    }

    public function changePassword(int $userId, string $current, string $new, string $repeat, bool $pwnedCheck = false): void
    {
        $user = $this->user($userId);
        if (!password_verify($current, $user['password_hash'])) {
            throw new GameError('err.password_current');
        }
        Passwords::check($new, $user['email'], $user['display_name'], $pwnedCheck);
        if ($new !== $repeat) {
            throw new GameError('err.password_repeat');
        }
        if (hash_equals($current, $new)) {
            throw new GameError('err.password_same');
        }
        $this->db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([Passwords::hash($new), $userId]);
    }

    /** Guarda la imagen recortada en cuadrado y reducida a 256 px, siempre como PNG, con nombre aleatorio. */
    public function setAvatar(int $userId, array $file): void
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
            throw new GameError('err.avatar');
        }
        if (($file['size'] ?? 0) > self::AVATAR_MAX_BYTES) {
            throw new GameError('err.avatar_size');
        }
        $info = @getimagesize($file['tmp_name']);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new GameError('err.avatar');
        }
        $src = @imagecreatefromstring((string) file_get_contents($file['tmp_name']));
        if (!$src) {
            throw new GameError('err.avatar');
        }
        $side = min($info[0], $info[1]);
        $dst = imagecreatetruecolor(self::AVATAR_PX, self::AVATAR_PX);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, intdiv($info[0] - $side, 2), intdiv($info[1] - $side, 2), self::AVATAR_PX, self::AVATAR_PX, $side, $side);
        if (!is_dir($this->avatarDir) && !mkdir($this->avatarDir, 0755, true) && !is_dir($this->avatarDir)) {
            throw new \RuntimeException('No se puede crear ' . $this->avatarDir);
        }
        // por si el servidor no aplica el .htaccess de public/: en esta carpeta nunca se ejecuta nada
        $guard = dirname($this->avatarDir) . '/.htaccess';
        if (!is_file($guard)) {
            @file_put_contents($guard, "Options -Indexes -ExecCGI\nRemoveHandler .php .phtml .phar\nRemoveType .php .phtml .phar\n"
                . "<FilesMatch \"\\.(?!png$)[^.]+$\">\n    Require all denied\n</FilesMatch>\n");
        }
        $name = bin2hex(random_bytes(12)) . '.png';
        imagepng($dst, $this->avatarDir . '/' . $name, 7);
        $old = $this->user($userId)['avatar'];
        $this->db->prepare('UPDATE users SET avatar = ? WHERE id = ?')->execute([$name, $userId]);
        $this->deleteFile($old);
    }

    public function removeAvatar(int $userId): void
    {
        $old = $this->user($userId)['avatar'];
        $this->db->prepare('UPDATE users SET avatar = NULL WHERE id = ?')->execute([$userId]);
        $this->deleteFile($old);
    }

    /**
     * Baja: se borran los datos personales (correo, nombre, contraseña, foto) y se revocan los tokens del cliente.
     * El historial económico se conserva anonimizado para que el libro de cuentas siga cuadrando.
     */
    public function delete(int $userId, string $password, bool $confirmed): void
    {
        $user = $this->user($userId);
        if (!$confirmed) {
            throw new GameError('err.delete_confirm');
        }
        if (!password_verify($password, $user['password_hash'])) {
            throw new GameError('err.password_current');
        }
        $this->db->beginTransaction();
        try {
            $this->db->prepare(
                "UPDATE users SET email = CONCAT('deleted-', id, '@invalid'), display_name = CONCAT('deleted-', id),
                        password_hash = ?, avatar = NULL, deleted_at = NOW(), totp_secret = NULL, totp_enabled_at = NULL,
                        session_epoch = session_epoch + 1 WHERE id = ?"
            )->execute([Passwords::hash(bin2hex(random_bytes(32))), $userId]);
            $this->db->prepare('UPDATE client_tokens SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL')->execute([$userId]);
            $this->db->prepare('DELETE FROM user_recovery_codes WHERE user_id = ?')->execute([$userId]);
            $this->db->prepare('DELETE FROM user_tokens WHERE user_id = ?')->execute([$userId]);
            $this->db->prepare('DELETE FROM security_events WHERE user_id = ?')->execute([$userId]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        $this->deleteFile($user['avatar']);
    }

    private function user(int $userId): array
    {
        $q = $this->db->prepare('SELECT * FROM users WHERE id = ? AND deleted_at IS NULL');
        $q->execute([$userId]);
        return $q->fetch() ?: throw new GameError('err.login');
    }

    private function deleteFile(?string $name): void
    {
        if ($name && preg_match('/^[a-f0-9]{24}\.png$/', $name) && is_file($this->avatarDir . '/' . $name)) {
            unlink($this->avatarDir . '/' . $name);
        }
    }
}
