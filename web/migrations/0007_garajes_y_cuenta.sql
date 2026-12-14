-- Hasta 50 garajes por ciudad, cada uno de una empresa distinta (antes había uno solo por ciudad).
-- garages pasa a guardar solo garajes con dueño; los libres son garage_slots menos los ocupados.
ALTER TABLE cities ADD COLUMN garage_slots SMALLINT UNSIGNED NOT NULL DEFAULT 50,
    ADD COLUMN garage_price_cents BIGINT NOT NULL DEFAULT 18000000;
ALTER TABLE garages ADD KEY ix_garage_city (city_code);
DELETE FROM garages WHERE owner_company_id IS NULL;
ALTER TABLE garages DROP PRIMARY KEY,
    ADD COLUMN id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST,
    ADD UNIQUE KEY uq_garage_city_company (city_code, owner_company_id);

-- Foto o logo del jugador (nombre del fichero en public/uploads/avatars) y baja de la cuenta.
ALTER TABLE users ADD COLUMN avatar VARCHAR(80) NULL, ADD COLUMN deleted_at DATETIME NULL;
