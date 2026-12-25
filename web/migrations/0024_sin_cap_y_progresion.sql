-- Decisión de Jorge (2026-12-25): el examen del CAP desaparece. Todos los jugadores tienen ya el C y el CAP, y el resto de
-- carnets se consigue con kilómetros conducidos y pagando la tasa.
INSERT IGNORE INTO player_licenses (player_id, license_code)
SELECT p.id, l.code FROM players p JOIN license_types l ON l.code IN ('C', 'CAP');

-- Kilómetros al ritmo de unos 1.000 por hora de juego real. El C+E y el ADR siguen precios de autoescuela en España; el
-- transporte internacional y el especial no son permisos en la realidad, y su tasa es la formación que piden las empresas.
UPDATE license_types SET price_eur = 0, requires = NULL, min_km = 0 WHERE code IN ('C', 'CAP');
UPDATE license_types SET price_eur = 1500, requires = 'C', min_km = 1500 WHERE code = 'CE';
UPDATE license_types SET price_eur = 400, requires = 'CE', min_km = 6000 WHERE code = 'LONG_DIST';
-- El ADR básico cubre todas las clases menos los explosivos (clase 1, primer bit de la máscara de ETS2)
UPDATE license_types SET price_eur = 350, requires = 'LONG_DIST', min_km = 15000, skill_value = 62 WHERE code = 'ADR_BASIC';
UPDATE license_types SET price_eur = 250, requires = 'ADR_BASIC', min_km = 30000,
    name = 'ADR cisternas y explosivos', name_en = 'ADR tanks and explosives' WHERE code = 'ADR_TANK';
UPDATE cargo_types SET required_license = 'ADR_TANK' WHERE code IN ('ammunition', 'dynamite', 'explosives', 'fireworks');
UPDATE license_types SET price_eur = 900, requires = 'LONG_DIST', min_km = 60000 WHERE code = 'HEAVY';

-- Devolución de las tasas de examen de la carrera actual: quien empieza ahora ya no las paga.
CREATE TEMPORARY TABLE tmp_refund (account_id BIGINT UNSIGNED PRIMARY KEY, player_id BIGINT UNSIGNED NOT NULL, cents BIGINT NOT NULL);
INSERT INTO tmp_refund
SELECT a.id, a.owner_id, -SUM(lp.amount_cents)
FROM ledger_accounts a
JOIN players p ON p.id = a.owner_id
JOIN users u ON u.id = p.user_id AND u.deleted_at IS NULL
JOIN ledger_postings lp ON lp.account_id = a.id
JOIN ledger_transactions t ON t.id = lp.transaction_id AND t.reference_type = 'license_exam'
WHERE a.owner_type = 'player' AND a.kind = 'cash'
GROUP BY a.id, a.owner_id
HAVING SUM(lp.amount_cents) < 0;

INSERT INTO ledger_transactions (description, reference_type, reference_id, game_time_min)
SELECT 'Devolución de las tasas del CAP', 'license_refund', r.player_id, p.game_time_min
FROM tmp_refund r JOIN players p ON p.id = r.player_id;

INSERT INTO ledger_postings (transaction_id, account_id, amount_cents)
SELECT t.id, r.account_id, r.cents
FROM ledger_transactions t JOIN tmp_refund r ON r.player_id = t.reference_id WHERE t.reference_type = 'license_refund';

INSERT INTO ledger_postings (transaction_id, account_id, amount_cents)
SELECT t.id, (SELECT MIN(id) FROM ledger_accounts WHERE owner_type = 'system' AND owner_id IS NULL AND kind = 'training'), -r.cents
FROM ledger_transactions t JOIN tmp_refund r ON r.player_id = t.reference_id WHERE t.reference_type = 'license_refund';
DROP TEMPORARY TABLE tmp_refund;

-- Las entregas reales cuentan como experiencia desde la 0023. Se suman las anteriores, salvo los exámenes aprobados, que ya contaron.
UPDATE players p JOIN (
    SELECT player_id, ROUND(SUM(distance_km)) AS km FROM trips
    WHERE status = 'delivered' AND job_id IS NULL AND COALESCE(exam, '') <> 'passed'
      AND finished_at < COALESCE((SELECT MIN(applied_at) FROM schema_migrations WHERE version LIKE '0023%'), NOW() + INTERVAL 1 DAY)
    GROUP BY player_id
) t ON t.player_id = p.id
SET p.driven_km = p.driven_km + t.km;

-- Las ofertas abiertas se rehacen con las distancias y los carnets nuevos.
UPDATE jobs SET status = 'cancelled' WHERE status = 'open' AND issuer_type = 'system';

ALTER TABLE trips DROP COLUMN exam;
DROP TABLE license_exams;
