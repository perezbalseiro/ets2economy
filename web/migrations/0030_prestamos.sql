-- Préstamos bancarios para comprar vehículos. Las fechas van con el reloj de juego del jugador (players.game_time_min):
-- quien no juega no acumula cuotas. El capital pendiente es también el saldo, en negativo, de la cuenta 'loan' del jugador.

CREATE TABLE loans (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    player_id        BIGINT UNSIGNED NOT NULL,
    vehicle_id       BIGINT UNSIGNED NULL,          -- garantía; NULL si el vehículo ya no existe
    vehicle_name     VARCHAR(120) NOT NULL,         -- modelo y matrícula al firmar
    status           ENUM('active','claim','paid') NOT NULL DEFAULT 'active', -- claim: embargado y con deuda por pagar
    price_cents      BIGINT NOT NULL,
    principal_cents  BIGINT NOT NULL,
    fee_cents        BIGINT NOT NULL,               -- comisión de apertura
    rate_bp          SMALLINT UNSIGNED NOT NULL,    -- interés nominal anual (TIN) en puntos básicos: 850 = 8,50 %
    months           TINYINT UNSIGNED NOT NULL,
    started_game_min INT UNSIGNED NOT NULL,
    seized_game_min  INT UNSIGNED NULL,
    seized_cents     BIGINT NULL,                   -- en cuánto lo tasó el banco al embargarlo
    closed_game_min  INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_loan_player FOREIGN KEY (player_id) REFERENCES players(id),
    CONSTRAINT fk_loan_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE SET NULL,
    KEY ix_loan_player (player_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE loan_installments (
    loan_id         BIGINT UNSIGNED NOT NULL,
    n               SMALLINT UNSIGNED NOT NULL,
    due_game_min    INT UNSIGNED NOT NULL,
    principal_cents BIGINT NOT NULL,
    interest_cents  BIGINT NOT NULL,
    missed          BOOLEAN NOT NULL DEFAULT FALSE, -- no había dinero el día del cobro
    late_cents      BIGINT NOT NULL DEFAULT 0,      -- comisión por impago e intereses de demora
    paid_game_min   INT UNSIGNED NULL,
    PRIMARY KEY (loan_id, n),
    CONSTRAINT fk_installment_loan FOREIGN KEY (loan_id) REFERENCES loans(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Texto en vez de ENUM: así añadir un tipo (aquí, 'bank') no obliga a repetir la lista entera en cada migración.
ALTER TABLE vehicle_transfers MODIFY kind VARCHAR(20) NOT NULL;
