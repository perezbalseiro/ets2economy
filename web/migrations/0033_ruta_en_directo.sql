-- Mapa en directo: ruta hasta el destino por las carreteras de ETS2, {"trip", "at", "total", "km", "points": [[x, y], ...]}.
-- Se calcula al empezar el porte y al desviarse, no cada vez que alguien mira el mapa.
ALTER TABLE player_live ADD COLUMN route MEDIUMTEXT NULL;
