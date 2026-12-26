-- Las consultas que más se repiten: el último evento de un tipo de cada jugador (mapa en directo, página del programa) y el
-- saldo de una cuenta, que así se suma leyendo solo el índice.
ALTER TABLE telemetry_events ADD KEY ix_player_type (player_id, event_type, id);
ALTER TABLE ledger_postings ADD KEY ix_account_amount (account_id, amount_cents), DROP KEY ix_account;
