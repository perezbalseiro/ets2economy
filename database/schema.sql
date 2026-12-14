-- ETS2 Economy: esquema inicial (fase 0). MySQL 8 / MariaDB 10.6+, InnoDB, utf8mb4.
-- Regla de oro: el dinero solo cambia mediante asientos en ledger_postings (libro contable de doble entrada).

SET NAMES utf8mb4;

CREATE TABLE users (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email         VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    display_name  VARCHAR(60)  NOT NULL UNIQUE,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tokens del cliente de escritorio (uno por PC). Se guarda solo el hash.
CREATE TABLE client_tokens (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id      BIGINT UNSIGNED NOT NULL,
    token_hash   CHAR(64) NOT NULL UNIQUE,
    label        VARCHAR(60) NOT NULL,
    last_used_at DATETIME NULL,
    revoked_at   DATETIME NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mapa: se carga desde los datos del juego. dlc NULL = mapa base.
CREATE TABLE countries (
    code      VARCHAR(16) PRIMARY KEY,           -- id del juego: spain, germany...
    name      VARCHAR(60) NOT NULL,
    dlc       VARCHAR(40) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cities (
    code         VARCHAR(16) PRIMARY KEY,        -- id del juego: valencia, madrid...
    name         VARCHAR(60) NOT NULL,
    country_code VARCHAR(16) NOT NULL,
    dlc          VARCHAR(40) NULL,
    pos_x        FLOAT NULL,
    pos_z        FLOAT NULL,
    FOREIGN KEY (country_code) REFERENCES countries(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jugador (conductor). Uno por usuario.
CREATE TABLE players (
    id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id           BIGINT UNSIGNED NOT NULL UNIQUE,
    residence_city    VARCHAR(16) NOT NULL,      -- ciudad de residencia = hq_city del perfil
    current_city      VARCHAR(16) NOT NULL,
    stage             ENUM('employee','self_employed','company') NOT NULL DEFAULT 'employee',
    reputation        INT NOT NULL DEFAULT 0,
    game_time_min     INT UNSIGNED NOT NULL DEFAULT 0, -- reloj de juego del jugador
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (residence_city) REFERENCES cities(code),
    FOREIGN KEY (current_city) REFERENCES cities(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- DLC que tiene cada jugador (leídos de info.sii). Limita ciudades, trabajos y garajes.
CREATE TABLE player_dlcs (
    player_id BIGINT UNSIGNED NOT NULL,
    dlc       VARCHAR(40) NOT NULL,
    seen_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (player_id, dlc),
    FOREIGN KEY (player_id) REFERENCES players(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Carnets y certificados.
CREATE TABLE license_types (
    code        VARCHAR(20) PRIMARY KEY,         -- C, CE, CAP, ADR_BASIC, ADR_TANK, ...
    name        VARCHAR(80) NOT NULL,
    price_eur   DECIMAL(10,2) NOT NULL,
    requires    VARCHAR(20) NULL,
    min_km      INT UNSIGNED NOT NULL DEFAULT 0,
    game_skill  VARCHAR(20) NULL,                -- habilidad del juego que desbloquea (adr, heavy...)
    skill_value TINYINT UNSIGNED NULL,
    FOREIGN KEY (requires) REFERENCES license_types(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE player_licenses (
    player_id    BIGINT UNSIGNED NOT NULL,
    license_code VARCHAR(20) NOT NULL,
    obtained_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_game_time_min INT UNSIGNED NULL,     -- CAP caduca a los 5 años de juego
    PRIMARY KEY (player_id, license_code),
    FOREIGN KEY (player_id) REFERENCES players(id),
    FOREIGN KEY (license_code) REFERENCES license_types(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Perfil de ETS2 generado por la web para el jugador.
CREATE TABLE game_profiles (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    player_id        BIGINT UNSIGNED NOT NULL UNIQUE,
    folder_name      VARCHAR(120) NOT NULL,      -- nombre del perfil en hexadecimal
    game_version     VARCHAR(20) NOT NULL,
    web_marker       CHAR(32) NOT NULL,          -- marca escrita en profile.sii
    last_save_sha256 CHAR(64) NULL,
    last_sync_at     DATETIME NULL,
    FOREIGN KEY (player_id) REFERENCES players(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE companies (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_player_id BIGINT UNSIGNED NOT NULL,
    name        VARCHAR(80) NOT NULL UNIQUE,
    slug        VARCHAR(90) NOT NULL UNIQUE,     -- URL pública (SEO)
    hq_city     VARCHAR(16) NOT NULL,
    has_community_license BOOLEAN NOT NULL DEFAULT FALSE,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (owner_player_id) REFERENCES players(id),
    FOREIGN KEY (hq_city) REFERENCES cities(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Libro contable de doble entrada. Cada cuenta pertenece a un jugador, una empresa o al sistema.
CREATE TABLE ledger_accounts (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_type ENUM('player','company','system') NOT NULL,
    owner_id   BIGINT UNSIGNED NULL,
    kind       VARCHAR(30) NOT NULL,             -- cash, loan, revenue, fuel, tolls, repairs, wages...
    UNIQUE KEY uq_owner_kind (owner_type, owner_id, kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ledger_transactions (
    id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    description    VARCHAR(200) NOT NULL,
    reference_type VARCHAR(30) NULL,             -- job, fuel, loan_payment, purchase...
    reference_id   BIGINT UNSIGNED NULL,
    game_time_min  INT UNSIGNED NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- La suma de amount_cents por transacción debe ser 0 (lo garantiza la capa PHP en una transacción SQL).
CREATE TABLE ledger_postings (
    id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    transaction_id BIGINT UNSIGNED NOT NULL,
    account_id     BIGINT UNSIGNED NOT NULL,
    amount_cents   BIGINT NOT NULL,
    FOREIGN KEY (transaction_id) REFERENCES ledger_transactions(id),
    FOREIGN KEY (account_id) REFERENCES ledger_accounts(id),
    KEY ix_account (account_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Garajes: uno por ciudad en todo el servidor (activo único).
CREATE TABLE garages (
    city_code        VARCHAR(16) PRIMARY KEY,    -- la PK garantiza que solo existe uno por ciudad
    owner_company_id BIGINT UNSIGNED NULL,       -- NULL = en venta
    size             TINYINT UNSIGNED NOT NULL DEFAULT 1, -- 1 pequeño, 3 mediano, 6 grande (status en el guardado)
    price_cents      BIGINT NOT NULL,
    acquired_at      DATETIME NULL,
    FOREIGN KEY (city_code) REFERENCES cities(code),
    FOREIGN KEY (owner_company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vehicles (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind            ENUM('truck','trailer') NOT NULL,
    model           VARCHAR(80) NOT NULL,        -- vehicle.volvo.fh16_2012, trailer_def...
    plate           VARCHAR(20) NOT NULL,
    owner_type      ENUM('player','company','dealer') NOT NULL,
    owner_id        BIGINT UNSIGNED NULL,
    garage_city     VARCHAR(16) NULL,
    odometer_km     INT UNSIGNED NOT NULL DEFAULT 0,
    -- desgaste 0..1 por pieza, como en el guardado (parte reparable / no reparable)
    wear_engine     DECIMAL(6,5) NOT NULL DEFAULT 0, wear_engine_unfixable DECIMAL(6,5) NOT NULL DEFAULT 0,
    wear_transmission DECIMAL(6,5) NOT NULL DEFAULT 0, wear_transmission_unfixable DECIMAL(6,5) NOT NULL DEFAULT 0,
    wear_cabin      DECIMAL(6,5) NOT NULL DEFAULT 0, wear_cabin_unfixable DECIMAL(6,5) NOT NULL DEFAULT 0,
    wear_chassis    DECIMAL(6,5) NOT NULL DEFAULT 0, wear_chassis_unfixable DECIMAL(6,5) NOT NULL DEFAULT 0,
    wear_wheels     DECIMAL(6,5) NOT NULL DEFAULT 0,
    fuel_relative   DECIMAL(6,5) NOT NULL DEFAULT 1,
    acquisition     ENUM('new','used','rented','leased') NOT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (garage_city) REFERENCES garages(city_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ofertas de trabajo. Un porte puede tener varios tramos (relevo A -> B -> C).
CREATE TABLE jobs (
    id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    issuer_type    ENUM('system','company') NOT NULL,
    issuer_id      BIGINT UNSIGNED NULL,
    cargo          VARCHAR(60) NOT NULL,         -- cargo.* del juego
    mass_kg        INT UNSIGNED NOT NULL,
    required_license VARCHAR(20) NOT NULL,
    reward_cents   BIGINT NOT NULL,
    deadline_game_time_min INT UNSIGNED NOT NULL,
    status         ENUM('open','assigned','in_progress','delivered','failed','cancelled') NOT NULL DEFAULT 'open',
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (required_license) REFERENCES license_types(code),
    KEY ix_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE job_legs (
    id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    job_id         BIGINT UNSIGNED NOT NULL,
    seq            TINYINT UNSIGNED NOT NULL,
    from_company   VARCHAR(60) NOT NULL,         -- company.volatile.<empresa>.<ciudad>
    from_city      VARCHAR(16) NOT NULL,
    to_company     VARCHAR(60) NOT NULL,
    to_city        VARCHAR(16) NOT NULL,
    distance_km    INT UNSIGNED NOT NULL,
    share_pct      DECIMAL(5,2) NOT NULL DEFAULT 100,
    driver_player_id BIGINT UNSIGNED NULL,
    cargo_damage   DECIMAL(6,5) NULL,
    started_game_time_min   INT UNSIGNED NULL,
    delivered_game_time_min INT UNSIGNED NULL,
    UNIQUE KEY uq_job_seq (job_id, seq),
    FOREIGN KEY (job_id) REFERENCES jobs(id),
    FOREIGN KEY (from_city) REFERENCES cities(code),
    FOREIGN KEY (to_city) REFERENCES cities(code),
    FOREIGN KEY (driver_player_id) REFERENCES players(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Telemetría recibida del cliente (en lotes). Se usa para validar viajes y el tacógrafo.
CREATE TABLE telemetry_events (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    player_id     BIGINT UNSIGNED NOT NULL,
    event_type    VARCHAR(30) NOT NULL,          -- sample, job_delivered, refuel, fine, tollgate, ferry, train...
    game_time_min INT UNSIGNED NOT NULL,
    payload       JSON NOT NULL,
    received_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (player_id) REFERENCES players(id),
    KEY ix_player_time (player_id, game_time_min)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Precio del gasóleo por país y semana (Weekly Oil Bulletin de la Comisión Europea).
CREATE TABLE fuel_prices (
    country_code  VARCHAR(16) NOT NULL,
    week_start    DATE NOT NULL,
    eur_per_litre DECIMAL(6,3) NOT NULL,
    PRIMARY KEY (country_code, week_start),
    FOREIGN KEY (country_code) REFERENCES countries(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
