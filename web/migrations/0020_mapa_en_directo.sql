-- Mapa en directo: camino recorrido en el porte en curso, {"trip": "origen|destino|carga", "points": [[x, y], ...]} en
-- coordenadas del mapa. Se vacía al cambiar de porte.
ALTER TABLE player_live ADD COLUMN trail JSON NULL;
