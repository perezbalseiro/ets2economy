-- Seguridad de las cuentas: verificación en dos pasos (TOTP, Google Authenticator), códigos de recuperación,
-- verificación del correo, recuperar la contraseña, cierre de sesión en todos los dispositivos,
-- límites de intentos por cuenta y registro de actividad de seguridad.

-- totp_secret va cifrado con AES-256-GCM y la clave app_key (que no está en la base de datos).
-- totp_last_step: último paso de 30 s aceptado, para que un mismo código no sirva dos veces.
-- session_epoch: al subirlo se invalidan todas las sesiones abiertas de la cuenta.
ALTER TABLE users
    ADD COLUMN totp_secret         VARCHAR(255) NULL,
    ADD COLUMN totp_enabled_at     DATETIME NULL,
    ADD COLUMN totp_last_step      BIGINT NULL,
    ADD COLUMN session_epoch       INT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN email_verified_at   DATETIME NULL,
    ADD COLUMN password_changed_at DATETIME NULL;

-- Códigos de recuperación de un solo uso (se guarda su HMAC, nunca el código).
CREATE TABLE user_recovery_codes (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    BIGINT UNSIGNED NOT NULL,
    code_hash  CHAR(64) NOT NULL,
    used_at    DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_user (user_id),
    FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Enlaces de un solo uso enviados por correo: recuperar la contraseña y verificar el correo. Solo el HMAC del token.
CREATE TABLE user_tokens (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    BIGINT UNSIGNED NOT NULL,
    purpose    VARCHAR(16) NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    email      VARCHAR(190) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at    DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_user_purpose (user_id, purpose),
    FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Límite de intentos por tipo (login, register, reset, 2fa, api) y por cuenta, no solo por IP.
ALTER TABLE login_attempts
    ADD COLUMN kind         VARCHAR(16) NOT NULL DEFAULT 'login',
    ADD COLUMN subject_hash CHAR(64) NULL,
    ADD COLUMN success      TINYINT(1) NOT NULL DEFAULT 0,
    ADD KEY ix_kind_ip (kind, ip_hash, created_at),
    ADD KEY ix_kind_subject (kind, subject_hash, created_at);

-- Actividad de seguridad que ve el propio usuario (entradas, cambios de contraseña, 2FA...). IP solo como HMAC.
CREATE TABLE security_events (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    BIGINT UNSIGNED NOT NULL,
    event      VARCHAR(32) NOT NULL,
    ip_hash    CHAR(64) NULL,
    user_agent VARCHAR(160) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_user_time (user_id, created_at),
    FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
