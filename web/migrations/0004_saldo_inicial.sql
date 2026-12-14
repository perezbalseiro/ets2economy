-- Todos los jugadores empiezan con 1.500 €, también los ya creados (decisión de Jorge, 2026-12-14).
-- Un asiento "Fondos iniciales" por jugador (reference_type = 'grant', reference_id = jugador), sin duplicar.

INSERT INTO ledger_accounts (owner_type, owner_id, kind)
SELECT 'system', NULL, 'grants' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ledger_accounts WHERE owner_type = 'system' AND owner_id IS NULL AND kind = 'grants');

INSERT INTO ledger_accounts (owner_type, owner_id, kind)
SELECT 'player', p.id, 'cash' FROM players p
WHERE NOT EXISTS (SELECT 1 FROM ledger_accounts a WHERE a.owner_type = 'player' AND a.owner_id = p.id AND a.kind = 'cash');

-- Jugadores que ya recibieron fondos iniciales (si alguno se registró con saldo) no reciben otro.
INSERT INTO ledger_transactions (description, reference_type, reference_id, game_time_min)
SELECT 'Fondos iniciales', 'grant', p.id, 0 FROM players p
WHERE NOT EXISTS (SELECT 1 FROM ledger_transactions t WHERE t.reference_type = 'grant' AND t.reference_id = p.id)
  AND NOT EXISTS (
      SELECT 1 FROM ledger_transactions t JOIN ledger_postings lp ON lp.transaction_id = t.id
      JOIN ledger_accounts a ON a.id = lp.account_id
      WHERE t.description = 'Fondos iniciales' AND a.owner_type = 'player' AND a.owner_id = p.id
  );

INSERT INTO ledger_postings (transaction_id, account_id, amount_cents)
SELECT t.id, (SELECT MIN(id) FROM ledger_accounts WHERE owner_type = 'system' AND owner_id IS NULL AND kind = 'grants'), -150000
FROM ledger_transactions t
WHERE t.reference_type = 'grant' AND NOT EXISTS (SELECT 1 FROM ledger_postings x WHERE x.transaction_id = t.id);

INSERT INTO ledger_postings (transaction_id, account_id, amount_cents)
SELECT t.id, a.id, 150000
FROM ledger_transactions t
JOIN ledger_accounts a ON a.owner_type = 'player' AND a.owner_id = t.reference_id AND a.kind = 'cash'
WHERE t.reference_type = 'grant'
  AND (SELECT COUNT(*) FROM ledger_postings x WHERE x.transaction_id = t.id) = 1;
