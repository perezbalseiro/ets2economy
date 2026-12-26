-- Seguros: pólizas anuales del vehículo (terceros o todo riesgo) y del conductor (carga y vehículo ajeno), partes y bonus-malus.
-- Los minutos son del reloj de juego del jugador (players.game_time_min).

CREATE TABLE insurance_policies (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    player_id     BIGINT UNSIGNED NOT NULL,
    product       ENUM('third','full','cargo','hired') NOT NULL,
    vehicle_id    BIGINT UNSIGNED NULL,              -- solo en third y full; sin clave ajena: la póliza se conserva si el vehículo desaparece
    vehicle_label VARCHAR(120) NOT NULL DEFAULT '',  -- modelo y matrícula al contratar
    status        ENUM('active','expired','cancelled') NOT NULL DEFAULT 'active',
    premium_cents BIGINT NOT NULL,                   -- prima de la anualidad en curso
    starts_min    INT UNSIGNED NOT NULL,
    ends_min      INT UNSIGNED NOT NULL,
    auto_renew    BOOLEAN NOT NULL DEFAULT TRUE,
    renewals      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_policy_player FOREIGN KEY (player_id) REFERENCES players(id),
    KEY ix_policy_player (player_id, status, ends_min),
    KEY ix_policy_vehicle (vehicle_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE insurance_claims (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    player_id     BIGINT UNSIGNED NOT NULL,
    kind          ENUM('third','own','hired','cargo') NOT NULL,
    status        ENUM('open','paid','waived','small','uninsured') NOT NULL, -- small: no pasa de la franquicia
    policy_id     BIGINT UNSIGNED NULL,
    vehicle_id    BIGINT UNSIGNED NULL,
    trip_id       BIGINT UNSIGNED NULL,
    loss_cents    BIGINT NOT NULL,
    excess_cents  BIGINT NOT NULL DEFAULT 0,
    payout_cents  BIGINT NOT NULL DEFAULT 0,         -- lo que paga la aseguradora si se da el parte
    game_time_min INT UNSIGNED NOT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_claim_player FOREIGN KEY (player_id) REFERENCES players(id),
    CONSTRAINT fk_claim_policy FOREIGN KEY (policy_id) REFERENCES insurance_policies(id),
    CONSTRAINT fk_claim_trip FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE SET NULL,
    KEY ix_claim_player (player_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historial del conductor para las aseguradoras. Se crea con la primera póliza y se revisa cada año.
CREATE TABLE insurance_drivers (
    player_id    BIGINT UNSIGNED PRIMARY KEY,
    bonus        SMALLINT UNSIGNED NOT NULL DEFAULT 100, -- coeficiente en centésimas: 50 a 350
    clean_years  SMALLINT UNSIGNED NOT NULL DEFAULT 0,   -- años seguidos sin partes
    floor_years  SMALLINT UNSIGNED NOT NULL DEFAULT 0,   -- años seguidos con el coeficiente mínimo
    claims       SMALLINT UNSIGNED NOT NULL DEFAULT 0,   -- partes del año en curso
    offences     SMALLINT UNSIGNED NOT NULL DEFAULT 0,   -- multas e infracciones del año en curso
    surcharge    TINYINT UNSIGNED NOT NULL DEFAULT 0,    -- recargo (%) por las multas del año anterior
    review_min   INT UNSIGNED NOT NULL,
    CONSTRAINT fk_insurance_driver FOREIGN KEY (player_id) REFERENCES players(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
