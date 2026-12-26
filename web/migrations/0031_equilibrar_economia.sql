-- Equilibrio de la economía. Las cifras y su porqué están en web/src/Domain/Economy.php.

-- El precio del trabajo pasa a ser el flete completo, que es lo que cobra quien lleva camión propio y paga sus gastos. Con el
-- camión de la empresa se cobra una parte. Queda en unos 2,15 v€/km de media con el C+E.
UPDATE cargo_types SET rate_cents_km = ROUND(rate_cents_km * 1.6);

-- Las ofertas abiertas se rehacen con las tarifas nuevas. A quien ya tiene un trabajo se le mantiene lo que iba a cobrar, que es
-- el 45 % del flete.
UPDATE jobs SET status = 'cancelled' WHERE status = 'open' AND issuer_type = 'system';
UPDATE jobs SET reward_cents = ROUND(reward_cents / 0.45) WHERE status IN ('assigned', 'in_progress') AND issuer_type = 'system';

-- Lo que se cobró de verdad por cada trabajo. En los anteriores era el importe entero, menos el 20 % si llegaba tarde.
ALTER TABLE jobs ADD COLUMN paid_cents BIGINT NULL AFTER reward_cents;
UPDATE jobs j SET j.paid_cents = COALESCE(
    (SELECT MAX(lp.amount_cents) FROM ledger_transactions t JOIN ledger_postings lp ON lp.transaction_id = t.id
     WHERE t.reference_type = 'job' AND t.reference_id = j.id), j.reward_cents)
WHERE j.status = 'delivered';

-- Gastos del viaje que paga el conductor cuando el camión es suyo o alquilado.
ALTER TABLE trips ADD COLUMN fuel_cents BIGINT NULL AFTER paid_cents, ADD COLUMN toll_cents BIGINT NULL AFTER fuel_cents;

-- Lo cobrado por cada multa. NULL = sin cobrar todavía. Las anteriores a este cambio se perdonan.
ALTER TABLE telemetry_events ADD COLUMN charged_cents INT UNSIGNED NULL;
UPDATE telemetry_events SET charged_cents = 0 WHERE event_type = 'fine';

-- Garajes: tres camiones caben en una nave de 200 m², no hacen falta los 500 de la 0016. Los €/m² y los factores de cada ciudad
-- son los mismos.
UPDATE cities SET garage_price_cents = GREATEST(2500000, 500000 * ROUND(garage_price_cents * 0.4 / 500000));
