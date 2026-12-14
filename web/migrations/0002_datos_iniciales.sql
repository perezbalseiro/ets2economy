-- Datos mínimos para probar (fase 0). El mapa completo se importará desde los ficheros del juego.
INSERT INTO countries (code, name, dlc) VALUES
 ('spain', 'España', 'eut2_iberia'), ('portugal', 'Portugal', 'eut2_iberia'),
 ('france', 'Francia', 'eut2_fr'), ('germany', 'Alemania', NULL);

INSERT INTO cities (code, name, country_code, dlc) VALUES
 ('valencia', 'Valencia', 'spain', 'eut2_iberia'), ('madrid', 'Madrid', 'spain', 'eut2_iberia'),
 ('barcelona', 'Barcelona', 'spain', 'eut2_iberia'), ('lisboa', 'Lisboa', 'portugal', 'eut2_iberia'),
 ('lyon', 'Lyon', 'france', 'eut2_fr'), ('berlin', 'Berlín', 'germany', NULL);

-- Precios de carnets orientativos, a calibrar.
INSERT INTO license_types (code, name, price_eur, requires, min_km, game_skill, skill_value) VALUES
 ('C', 'Permiso C', 0, NULL, 0, NULL, NULL),
 ('CE', 'Permiso C+E', 1200, 'C', 2000, NULL, NULL),
 ('CAP', 'CAP inicial', 2500, 'C', 0, NULL, NULL),
 ('ADR_BASIC', 'ADR básico', 450, 'CE', 10000, 'adr', 1),
 ('ADR_TANK', 'ADR cisternas', 350, 'ADR_BASIC', 25000, 'adr', 63),
 ('HEAVY', 'Cargas pesadas', 0, 'CE', 30000, 'heavy', 6),
 ('LONG_DIST', 'Transporte internacional', 0, 'CAP', 15000, 'long_dist', 6);
