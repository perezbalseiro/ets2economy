-- Petición de Jorge (2026-12-26): los vehículos del sistema se alquilan a través de cinco financieras con condiciones distintas.
-- Los contratos sin financiera (garajes, entre jugadores y los firmados antes de esta migración) siguen con sus reglas de siempre.
ALTER TABLE rentals
    ADD COLUMN lender         VARCHAR(20) NULL AFTER renter_player_id,      -- código en Lenders::ALL
    ADD COLUMN terms          JSON NULL AFTER lender,                       -- condiciones firmadas: no cambian aunque cambie la financiera
    ADD COLUMN deposit_cents  BIGINT NOT NULL DEFAULT 0 AFTER rent_cents,
    ADD COLUMN debt_cents     BIGINT NOT NULL DEFAULT 0 AFTER deposit_cents, -- lo que debe a la financiera, con recargos
    ADD COLUMN missed         TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER debt_cents, -- meses seguidos sin pagar
    ADD COLUMN billed_km      INT UNSIGNED NULL AFTER start_km,             -- cuentakilómetros hasta donde ya se ha facturado
    ADD COLUMN ended_game_min INT UNSIGNED NULL AFTER ended_at;             -- reloj de quien alquila
