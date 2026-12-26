-- Alta de empresas, reparto de los portes y paga de beneficios (petición de Jorge, 2026-12-26).
-- driver_share_pct: parte del beneficio de cada porte que cobra quien conduce. profit_share_pct: parte del beneficio de cada mes de
-- juego que cobra el dueño. month_start_min: cuándo empezó el mes en curso, con el reloj del dueño.
ALTER TABLE companies
    ADD COLUMN driver_share_pct TINYINT UNSIGNED NOT NULL DEFAULT 45,
    ADD COLUMN profit_share_pct TINYINT UNSIGNED NOT NULL DEFAULT 20,
    ADD COLUMN founded_game_min INT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN month_start_min INT UNSIGNED NOT NULL DEFAULT 0;

-- Meses cerrados. result_cents es el beneficio (o la pérdida) del mes y paid_cents, lo que cobró el dueño.
CREATE TABLE company_months (
    company_id   BIGINT UNSIGNED NOT NULL,
    ends_min     INT UNSIGNED NOT NULL,
    result_cents BIGINT NOT NULL,
    paid_cents   BIGINT NOT NULL,
    PRIMARY KEY (company_id, ends_min),
    CONSTRAINT fk_month_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lo que cobró quien conducía si el porte lo hizo para su empresa; NULL si lo cobró entero.
ALTER TABLE trips ADD COLUMN wage_cents BIGINT NULL AFTER paid_cents;
