-- Decisión de Jorge (2026-12-25): saldo inicial de 5.000 v€, también para los jugadores que ya existen.
-- Se suman 1.000 a quien empezó con 4.000 (de una vez o como 1.500 + 2.500). Solo cuenta la cuenta actual: las de antes de
-- un reinicio se llaman cash_cN. Quien se registre ya con 5.000 no entra.
CREATE TEMPORARY TABLE tmp_topup (account_id BIGINT UNSIGNED PRIMARY KEY, player_id BIGINT UNSIGNED NOT NULL);
INSERT INTO tmp_topup
SELECT a.id, p.id
FROM players p
JOIN users u ON u.id = p.user_id AND u.deleted_at IS NULL
JOIN ledger_accounts a ON a.owner_type = 'player' AND a.owner_id = p.id AND a.kind = 'cash'
JOIN ledger_postings lp ON lp.account_id = a.id
JOIN ledger_transactions t ON t.id = lp.transaction_id AND (t.reference_type IN ('grant', 'grant_topup') OR t.description = 'Fondos iniciales')
GROUP BY a.id, p.id
HAVING SUM(lp.amount_cents) = 400000;

INSERT INTO ledger_transactions (description, reference_type, reference_id, game_time_min)
SELECT 'Ajuste de fondos iniciales a 5.000', 'grant_topup', player_id, 0 FROM tmp_topup;

INSERT INTO ledger_postings (transaction_id, account_id, amount_cents)
SELECT t.id, (SELECT MIN(id) FROM ledger_accounts WHERE owner_type = 'system' AND owner_id IS NULL AND kind = 'grants'), -100000
FROM ledger_transactions t
WHERE t.reference_type = 'grant_topup' AND t.description = 'Ajuste de fondos iniciales a 5.000';

INSERT INTO ledger_postings (transaction_id, account_id, amount_cents)
SELECT t.id, m.account_id, 100000
FROM ledger_transactions t JOIN tmp_topup m ON m.player_id = t.reference_id
WHERE t.reference_type = 'grant_topup' AND t.description = 'Ajuste de fondos iniciales a 5.000';

DROP TEMPORARY TABLE tmp_topup;
