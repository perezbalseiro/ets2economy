-- Petición de Jorge (2026-12-26): diez bancos entre los que elegir, uno por país, con cuentas, ahorro, tarjeta, préstamos e inversiones.
-- El titular es siempre owner_type + owner_id, como en ledger_accounts: un jugador o su empresa. Las fechas van con el reloj de juego
-- del jugador (el del dueño, si es una empresa). Los bancos y sus condiciones están en web/src/Domain/Banks.php.

CREATE TABLE bank_customers (
    owner_type     ENUM('player','company') NOT NULL,
    owner_id       BIGINT UNSIGNED NOT NULL,
    bank_code      VARCHAR(20) NOT NULL,
    since_game_min INT UNSIGNED NOT NULL,
    next_close_min INT UNSIGNED NOT NULL,           -- próximo cierre de mes: intereses, comisiones y tarjeta
    PRIMARY KEY (owner_type, owner_id),
    KEY ix_customer_bank (bank_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tarjeta de crédito: lo que se debe es el saldo, en negativo, de la cuenta 'card' del titular.
CREATE TABLE bank_cards (
    owner_type    ENUM('player','company') NOT NULL,
    owner_id      BIGINT UNSIGNED NOT NULL,
    limit_cents   BIGINT NOT NULL,
    rate_bp       SMALLINT UNSIGNED NOT NULL,       -- interés anual de lo aplazado
    pay_all       BOOLEAN NOT NULL DEFAULT TRUE,    -- cada mes se paga entera; si no, el mínimo
    use_expenses  BOOLEAN NOT NULL DEFAULT TRUE,    -- paga gasóleo, peajes, multas y taller
    carried_cents BIGINT NOT NULL DEFAULT 0,        -- parte de la deuda que ya genera intereses
    missed        TINYINT UNSIGNED NOT NULL DEFAULT 0, -- meses seguidos sin poder cobrarla: bloqueada
    PRIMARY KEY (owner_type, owner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Depósitos a plazo y fondos de inversión. Lo que valen es el saldo de las cuentas 'deposit' y 'fund' del titular.
CREATE TABLE bank_investments (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_type       ENUM('player','company') NOT NULL,
    owner_id         BIGINT UNSIGNED NOT NULL,
    bank_code        VARCHAR(20) NOT NULL,
    product          VARCHAR(20) NOT NULL,          -- deposit o el código del fondo
    amount_cents     BIGINT NOT NULL,               -- lo que se puso
    value_cents      BIGINT NOT NULL,               -- lo que vale hoy (sin los intereses del depósito, que se pagan al final)
    rate_bp          SMALLINT UNSIGNED NOT NULL,    -- interés anual del depósito o comisión anual del fondo
    months           TINYINT UNSIGNED NULL,         -- plazo del depósito
    history          JSON NULL,                     -- valor del fondo al acabar cada mes
    started_game_min INT UNSIGNED NOT NULL,
    next_game_min    INT UNSIGNED NOT NULL,         -- vencimiento del depósito o próxima revisión del fondo
    closed_game_min  INT UNSIGNED NULL,
    KEY ix_investment_owner (owner_type, owner_id, closed_game_min)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Préstamos: también de empresas, de un banco concreto y con un garaje como garantía. player_id sigue siendo quien firma.
-- Los vigentes no cambian de condiciones: se quedan sin bank_code.
ALTER TABLE loans
    ADD COLUMN owner_type ENUM('player','company') NOT NULL DEFAULT 'player' AFTER player_id,
    ADD COLUMN owner_id BIGINT UNSIGNED NULL AFTER owner_type,
    ADD COLUMN bank_code VARCHAR(20) NULL AFTER owner_id,
    ADD COLUMN purpose ENUM('purchase','pledge') NOT NULL DEFAULT 'purchase' AFTER bank_code, -- pledge: dinero libre sobre algo que ya se tiene
    ADD COLUMN garage_id BIGINT UNSIGNED NULL AFTER vehicle_id,
    ADD COLUMN early_bp SMALLINT UNSIGNED NOT NULL DEFAULT 100 AFTER rate_bp,  -- compensación por adelantar capital
    ADD COLUMN held_game_min INT UNSIGNED NULL AFTER started_game_min,         -- bien retenido por impago
    ADD CONSTRAINT fk_loan_garage FOREIGN KEY (garage_id) REFERENCES garages(id) ON DELETE SET NULL,
    ADD KEY ix_loan_owner (owner_type, owner_id, status);
UPDATE loans SET owner_id = player_id;
ALTER TABLE loans MODIFY owner_id BIGINT UNSIGNED NOT NULL;
