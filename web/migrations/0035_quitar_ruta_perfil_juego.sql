-- Petición de Jorge (2026-12-26): el programa encuentra solo la carpeta de ETS2 en Documentos, así que la web ya no la pregunta
-- ni guarda la ruta del PC del jugador (la añadió la 0013).
ALTER TABLE users DROP COLUMN game_profile_path;
