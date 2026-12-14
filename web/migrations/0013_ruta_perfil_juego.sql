-- Petición de Jorge (2026-12-14): cada jugador indica en su perfil la carpeta de perfiles de ETS2 de su PC,
-- porque cada uno la tiene en un sitio distinto. El tracker la recibe por la API.
ALTER TABLE users ADD COLUMN game_profile_path VARCHAR(400) NULL;
