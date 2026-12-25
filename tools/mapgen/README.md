# Generador del mapa

`cities.tsv` es la lista de las 388 ciudades de ETS2 (todos los DLC publicados), la misma que carga la migración
`0006_ciudades_completas.sql`. `npm install && npm run build` regenera `europe.svg` con costas, fronteras y una red de
carreteras aproximada (cada ciudad unida a sus vecinas más cercanas por tierra). El SVG tiene 1000 unidades de margen a cada lado (PAD) para llenar pantallas anchas. Si cambian los límites del mapa, copia
`scale`, `tx` y `ty` que imprime el script en `web/src/Domain/MapProjection.php`.

`node graph.mjs` escribe esa misma red como pares de ciudades en `web/src/Domain/data/roads.php`; con ella se trazan las rutas
de los camiones en directo. Hay que repetirlo si cambian las ciudades.

`python3 game_grid.py ciudades.json` (necesita numpy) calcula cómo pasar las coordenadas de ETS2 al mapa y escribe
`web/src/Domain/data/game_grid.php`. La entrada, que no está en el repositorio, lleva la posición real y la del juego de cada
ciudad; las del juego salen de los `CityArea` de `base_map.scs` y de los DLC de mapas.
