-- Petición de Jorge (2026-12-26): cada jugador puede crear su empresa y tener dos cuentas, la personal y la de la empresa.
-- El dinero no cambia de sitio: la personal sigue siendo la cuenta 'cash' del jugador en ledger_accounts y la de la empresa será
-- la 'cash' de la empresa, que empieza a cero. Aquí solo se asegura que cada jugador tenga una empresa como mucho.
ALTER TABLE companies ADD UNIQUE KEY uq_company_owner (owner_player_id);
