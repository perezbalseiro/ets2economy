-- Decisiones de Jorge (2026-12-14): saldo inicial de 4.000 v€ (Euro Virtual), también para los jugadores que ya
-- existen, y CAP obligatorio con examen práctico (tasa + trayecto con camión de autoescuela).

-- A quien recibió los 1.500 iniciales se le suman 2.500 para llegar a 4.000. Una sola vez por jugador.
INSERT INTO ledger_transactions (description, reference_type, reference_id, game_time_min)
SELECT 'Ajuste de fondos iniciales', 'grant_topup', t.reference_id, 0
FROM ledger_transactions t
JOIN ledger_postings lp ON lp.transaction_id = t.id
JOIN ledger_accounts a ON a.id = lp.account_id AND a.owner_type = 'player' AND a.owner_id = t.reference_id AND a.kind = 'cash'
WHERE t.reference_type = 'grant' AND lp.amount_cents = 150000
  AND NOT EXISTS (SELECT 1 FROM ledger_transactions x WHERE x.reference_type = 'grant_topup' AND x.reference_id = t.reference_id);

INSERT INTO ledger_postings (transaction_id, account_id, amount_cents)
SELECT t.id, (SELECT MIN(id) FROM ledger_accounts WHERE owner_type = 'system' AND owner_id IS NULL AND kind = 'grants'), -250000
FROM ledger_transactions t
WHERE t.reference_type = 'grant_topup' AND NOT EXISTS (SELECT 1 FROM ledger_postings x WHERE x.transaction_id = t.id);

INSERT INTO ledger_postings (transaction_id, account_id, amount_cents)
SELECT t.id, a.id, 250000
FROM ledger_transactions t
JOIN ledger_accounts a ON a.owner_type = 'player' AND a.owner_id = t.reference_id AND a.kind = 'cash'
WHERE t.reference_type = 'grant_topup'
  AND (SELECT COUNT(*) FROM ledger_postings x WHERE x.transaction_id = t.id) = 1;

-- Exámenes prácticos de la autoescuela (de momento, el del CAP). Cada intento paga su tasa.
CREATE TABLE license_exams (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    player_id     BIGINT UNSIGNED NOT NULL,
    license_code  VARCHAR(20) NOT NULL,
    fee_cents     BIGINT NOT NULL,
    from_city     VARCHAR(16) NOT NULL,
    to_city       VARCHAR(16) NOT NULL,
    distance_km   INT UNSIGNED NOT NULL,
    status        ENUM('in_progress','passed','failed') NOT NULL DEFAULT 'in_progress',
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finished_at   DATETIME NULL,
    KEY ix_exam_player (player_id, status),
    CONSTRAINT fk_exam_player FOREIGN KEY (player_id) REFERENCES players(id),
    CONSTRAINT fk_exam_from FOREIGN KEY (from_city) REFERENCES cities(code),
    CONSTRAINT fk_exam_to FOREIGN KEY (to_city) REFERENCES cities(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
