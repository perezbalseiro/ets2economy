-- Decisión de Jorge (2026-12-26): el CAP deja de ser un título aparte y va unido al permiso C.
INSERT IGNORE INTO player_licenses (player_id, license_code) SELECT player_id, 'C' FROM player_licenses WHERE license_code = 'CAP';
DELETE FROM player_licenses WHERE license_code = 'CAP';
DELETE FROM license_types WHERE code = 'CAP';
UPDATE license_types SET name = 'Permiso C + CAP', name_en = 'Category C + CPC licence' WHERE code = 'C';
