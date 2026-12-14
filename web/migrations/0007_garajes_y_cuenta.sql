-- Hasta 50 garajes por ciudad, cada uno de una empresa distinta (antes había uno solo por ciudad).
-- garages pasa a guardar solo garajes con dueño; los libres son garage_slots menos los ocupados.
-- Se puede volver a ejecutar: el primer intento en producción (MySQL 8.4) se quedó a medias porque no deja
-- quitar la clave primaria de garages mientras la usa la clave ajena de vehicles.garage_city, así que la tabla se
-- reconstruye y vehicles.garage_city pasa a apuntar a la ciudad (el garaje es el de su empresa en esa ciudad).

SET @has_slots = (SELECT COUNT(*) FROM information_schema.columns
                   WHERE table_schema = DATABASE() AND table_name = 'cities' AND column_name = 'garage_slots');
SET @sql = IF(@has_slots = 0,
    'ALTER TABLE cities ADD COLUMN garage_slots SMALLINT UNSIGNED NOT NULL DEFAULT 50, ADD COLUMN garage_price_cents BIGINT NOT NULL DEFAULT 18000000',
    'DO 0');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @fk = (SELECT constraint_name FROM information_schema.key_column_usage
           WHERE table_schema = DATABASE() AND table_name = 'vehicles' AND column_name = 'garage_city'
             AND referenced_table_name = 'garages' LIMIT 1);
SET @sql = IF(@fk IS NULL, 'DO 0', CONCAT('ALTER TABLE vehicles DROP FOREIGN KEY `', @fk, '`'));
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

DROP TABLE IF EXISTS garages_new;
CREATE TABLE garages_new (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    city_code        VARCHAR(16) NOT NULL,
    owner_company_id BIGINT UNSIGNED NOT NULL,
    size             TINYINT UNSIGNED NOT NULL DEFAULT 1,    -- 1 pequeño, 3 mediano, 6 grande (status en el guardado)
    price_cents      BIGINT NOT NULL,
    acquired_at      DATETIME NULL,
    UNIQUE KEY uq_garage_city_company (city_code, owner_company_id),
    KEY ix_garage_company (owner_company_id),
    CONSTRAINT fk_garage_city FOREIGN KEY (city_code) REFERENCES cities(code),
    CONSTRAINT fk_garage_company FOREIGN KEY (owner_company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO garages_new (city_code, owner_company_id, size, price_cents, acquired_at)
SELECT city_code, owner_company_id, size, price_cents, acquired_at FROM garages WHERE owner_company_id IS NOT NULL;
DROP TABLE garages;
RENAME TABLE garages_new TO garages;

SET @has_fk = (SELECT COUNT(*) FROM information_schema.key_column_usage
               WHERE table_schema = DATABASE() AND table_name = 'vehicles' AND column_name = 'garage_city'
                 AND referenced_table_name = 'cities');
SET @sql = IF(@has_fk = 0, 'ALTER TABLE vehicles ADD CONSTRAINT fk_vehicle_garage_city FOREIGN KEY (garage_city) REFERENCES cities(code)', 'DO 0');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

-- Foto o logo del jugador (nombre del fichero en public/uploads/avatars) y baja de la cuenta.
SET @has_avatar = (SELECT COUNT(*) FROM information_schema.columns
                    WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'avatar');
SET @sql = IF(@has_avatar = 0, 'ALTER TABLE users ADD COLUMN avatar VARCHAR(80) NULL, ADD COLUMN deleted_at DATETIME NULL', 'DO 0');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;
