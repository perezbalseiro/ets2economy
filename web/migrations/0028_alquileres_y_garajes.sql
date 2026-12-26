-- Petición de Jorge (2026-12-25): camiones y garajes se compran y se alquilan, al sistema y a otros jugadores.
-- vehicles.renter_player_id la crea la 0026.

-- Garajes: también de jugadores (hasta ahora solo de empresas) y alquilados. Sin dueño = del sistema, que lo alquila.
-- places son las plazas de camión, 3 o 5; sustituye a size, que seguía una numeración del guardado equivocada.
ALTER TABLE garages
    MODIFY owner_company_id BIGINT UNSIGNED NULL,
    ADD COLUMN owner_player_id BIGINT UNSIGNED NULL AFTER owner_company_id,
    ADD COLUMN renter_player_id BIGINT UNSIGNED NULL AFTER owner_player_id,
    CHANGE size places TINYINT UNSIGNED NOT NULL DEFAULT 3,
    ADD UNIQUE KEY uq_garage_city_player (city_code, owner_player_id),
    ADD UNIQUE KEY uq_garage_city_renter (city_code, renter_player_id),
    ADD CONSTRAINT fk_garage_player FOREIGN KEY (owner_player_id) REFERENCES players(id),
    ADD CONSTRAINT fk_garage_renter FOREIGN KEY (renter_player_id) REFERENCES players(id);
UPDATE garages SET places = IF(places >= 6, 5, 3);

-- Anuncios: price_cents es el precio de venta y rent_cents el alquiler al mes. Un anuncio puede tener uno o los dos.
ALTER TABLE vehicle_listings
    MODIFY price_cents BIGINT NULL,
    ADD COLUMN rent_cents BIGINT NULL AFTER price_cents,
    MODIFY status ENUM('active','sold','rented','withdrawn') NOT NULL DEFAULT 'active';

CREATE TABLE garage_listings (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    garage_id   BIGINT UNSIGNED NOT NULL,
    price_cents BIGINT NULL,
    rent_cents  BIGINT NULL,
    description VARCHAR(500) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_garage_listing (garage_id),
    CONSTRAINT fk_garage_listing FOREIGN KEY (garage_id) REFERENCES garages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Contratos de alquiler. El dueño es el que tenga el vehículo o el garaje en cada momento, así que no se repite aquí.
-- Los meses se pagan por adelantado y corren con el reloj de juego de quien alquila.
CREATE TABLE rentals (
    id                  BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    asset               ENUM('vehicle','garage') NOT NULL,
    asset_id            BIGINT UNSIGNED NOT NULL,
    renter_player_id    BIGINT UNSIGNED NOT NULL,
    rent_cents          BIGINT NOT NULL,                 -- al mes
    started_game_min    INT UNSIGNED NOT NULL,
    paid_until_game_min INT UNSIGNED NOT NULL,
    last_paid_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    notice              BOOLEAN NOT NULL DEFAULT FALSE,  -- el dueño no renueva: acaba con el mes pagado
    status              ENUM('active','returned','ended','unpaid','idle') NOT NULL DEFAULT 'active',
    start_km            INT UNSIGNED NULL,
    end_km              INT UNSIGNED NULL,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ended_at            DATETIME NULL,
    CONSTRAINT fk_rental_renter FOREIGN KEY (renter_player_id) REFERENCES players(id),
    KEY ix_rental_asset (asset, asset_id, status),
    KEY ix_rental_status (status, last_paid_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
