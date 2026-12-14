-- Catálogo de vehículos (camiones, remolques propios y autobuses) con sus piezas y mejoras, y mercado de vehículos:
-- nuevos en concesionario, usados del concesionario, recompra por el concesionario y venta entre jugadores.

-- DLC de vehículos del juego (id del manifiesto, el mismo que envía info.sii).
CREATE TABLE vehicle_dlcs (
    code  VARCHAR(40) PRIMARY KEY,
    name  VARCHAR(80) NOT NULL,
    kind  ENUM('truck','trailer','bus','tuning','wheels','paint','cargo') NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Modelo de vehículo: vehicle.<code> en el juego (scania.r_2016, krone.coolliner...).
CREATE TABLE vehicle_models (
    code      VARCHAR(40) PRIMARY KEY,
    kind      ENUM('truck','trailer','bus') NOT NULL,
    brand     VARCHAR(40) NOT NULL,
    name      VARCHAR(80) NOT NULL,
    name_en   VARCHAR(80) NOT NULL,
    slug      VARCHAR(60) NOT NULL UNIQUE,
    dlc       VARCHAR(40) NULL,                  -- NULL = juego base
    sold_new  BOOLEAN NOT NULL DEFAULT TRUE,     -- FALSE = modelo descatalogado: solo de segunda mano
    electric  BOOLEAN NOT NULL DEFAULT FALSE,
    sort      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    KEY ix_model_kind (kind, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Piezas y mejoras. model_code '_truck' / '_trailer' = ruedas y neumáticos comunes a todos los camiones / remolques.
-- slot: chassis, cabin, engine, transmission, interior, head_light, paint_job, body, accessory/<hueco>, wheel/<hueco>...
-- code: ruta del fichero del juego relativa al modelo, sin .sii (engine/dc16_770).
CREATE TABLE vehicle_parts (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    model_code   VARCHAR(40) NOT NULL,
    kind         ENUM('truck','trailer','bus') NOT NULL,
    slot         VARCHAR(40) NOT NULL,
    code         VARCHAR(100) NOT NULL,
    unit         VARCHAR(60) NOT NULL DEFAULT '',      -- nombre corto de la unidad en el juego (lo usa suitable_for)
    name         VARCHAR(120) NOT NULL,
    name_en      VARCHAR(120) NOT NULL,
    price_cents  INT UNSIGNED NOT NULL,
    unlock_level TINYINT UNSIGNED NOT NULL DEFAULT 0,  -- nivel del juego (orientativo)
    part_type    ENUM('factory','aftermarket','licensed') NOT NULL DEFAULT 'factory',
    dlc          VARCHAR(40) NULL,
    specs        JSON NULL,                            -- hp, torque_nm, gears, kerb_kg, info...
    suitable_for VARCHAR(1000) NULL,                   -- unidades (unit) con las que es compatible, separadas por comas
    UNIQUE KEY uq_part (model_code, code),
    KEY ix_part_slot (model_code, slot)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Configuraciones que vende nuevas el concesionario (las del juego). parts: lista JSON de códigos de pieza.
CREATE TABLE vehicle_configs (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    model_code  VARCHAR(40) NOT NULL,
    code        VARCHAR(60) NOT NULL UNIQUE,
    name        VARCHAR(80) NOT NULL,
    name_en     VARCHAR(80) NOT NULL,
    dlc         VARCHAR(40) NULL,
    price_cents BIGINT NOT NULL,
    parts       JSON NOT NULL,
    CONSTRAINT fk_config_model FOREIGN KEY (model_code) REFERENCES vehicle_models(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vehículos: modelo del catálogo, valor a nuevo (suma de sus piezas) y autobuses.
ALTER TABLE vehicles
    MODIFY kind ENUM('truck','trailer','bus') NOT NULL,
    ADD COLUMN model_code VARCHAR(40) NULL AFTER model,
    ADD COLUMN new_value_cents BIGINT NOT NULL DEFAULT 0,
    ADD COLUMN purchase_price_cents BIGINT NULL,
    ADD COLUMN built_game_time_min INT UNSIGNED NULL,
    ADD CONSTRAINT fk_vehicle_model FOREIGN KEY (model_code) REFERENCES vehicle_models(code),
    ADD KEY ix_vehicle_owner (owner_type, owner_id);

-- Piezas montadas en cada vehículo (una por hueco).
CREATE TABLE vehicle_installed_parts (
    vehicle_id   BIGINT UNSIGNED NOT NULL,
    slot         VARCHAR(40) NOT NULL,
    part_id      INT UNSIGNED NOT NULL,
    installed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (vehicle_id, slot),
    CONSTRAINT fk_vip_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(id),
    CONSTRAINT fk_vip_part FOREIGN KEY (part_id) REFERENCES vehicle_parts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Anuncios: del concesionario (seller_type system) o de jugadores y empresas (precio libre).
ALTER TABLE vehicle_listings
    ADD COLUMN description VARCHAR(500) NULL,
    ADD COLUMN buyer_type ENUM('player','company') NULL,
    ADD COLUMN buyer_id BIGINT UNSIGNED NULL,
    ADD COLUMN closed_at DATETIME NULL,
    DROP INDEX vehicle_id,
    ADD KEY ix_listing_vehicle (vehicle_id, status),
    ADD KEY ix_listing_seller (seller_type, seller_id, status);

-- Historial de cambios de dueño (compra nueva, recompra del concesionario, venta del concesionario, venta entre jugadores).
CREATE TABLE vehicle_transfers (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vehicle_id  BIGINT UNSIGNED NOT NULL,
    kind        ENUM('new','dealer_used','dealer_buyback','private') NOT NULL,
    from_type   ENUM('player','company','dealer') NOT NULL,
    from_id     BIGINT UNSIGNED NULL,
    to_type     ENUM('player','company','dealer') NOT NULL,
    to_id       BIGINT UNSIGNED NULL,
    price_cents BIGINT NOT NULL,
    odometer_km INT UNSIGNED NOT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_transfer_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(id),
    KEY ix_transfer_vehicle (vehicle_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
