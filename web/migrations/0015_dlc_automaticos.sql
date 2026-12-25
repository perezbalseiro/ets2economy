-- Detección automática de los DLC al conectar el cliente.
-- Los códigos de cuatro DLC no eran los del juego (vistos en info.sii de la 1.62), así que nunca coincidían con los del
-- jugador: Road to the Black Sea, West Balkans, Krone y Feldbinder.

CREATE TEMPORARY TABLE tmp_dlc (old_code VARCHAR(40) PRIMARY KEY, new_code VARCHAR(40) NOT NULL)
    DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO tmp_dlc VALUES
    ('eut2_blkss', 'eut2_balkane'), ('eut2_balkan_w', 'eut2_balkanw'), ('krone', 'eut2_krone'), ('feldbinder', 'eut2_ffb');

-- cities y countries apuntan a dlcs con clave foránea: se crean los nuevos, se cambian las referencias y se quitan los viejos
INSERT INTO dlcs (code, name, slug) SELECT t.new_code, d.name, CONCAT('tmp-', d.slug) FROM dlcs d JOIN tmp_dlc t ON t.old_code = d.code;
UPDATE cities c JOIN tmp_dlc t ON t.old_code = c.dlc SET c.dlc = t.new_code;
UPDATE countries c JOIN tmp_dlc t ON t.old_code = c.dlc SET c.dlc = t.new_code;
INSERT IGNORE INTO player_dlcs (player_id, dlc, seen_at) SELECT p.player_id, t.new_code, p.seen_at FROM player_dlcs p JOIN tmp_dlc t ON t.old_code = p.dlc;
DELETE p FROM player_dlcs p JOIN tmp_dlc t ON t.old_code = p.dlc;
DELETE d FROM dlcs d JOIN tmp_dlc t ON t.old_code = d.code;
UPDATE dlcs SET slug = SUBSTRING(slug, 5) WHERE slug LIKE 'tmp-%';
DROP TEMPORARY TABLE tmp_dlc;

-- Cuándo leyó el cliente los DLC instalados. NULL = todavía no: el jugador los marca a mano.
ALTER TABLE players ADD COLUMN dlcs_synced_at DATETIME NULL;
