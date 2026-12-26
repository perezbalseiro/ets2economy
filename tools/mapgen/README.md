# Generador del mapa

`cities.tsv` es la lista de las 388 ciudades de ETS2 (todos los DLC publicados), la misma que carga la migración
`0006_ciudades_completas.sql`. `npm install && npm run build` regenera `europe.svg` con costas y fronteras. El SVG tiene 1000
unidades de margen a cada lado (PAD) para llenar pantallas anchas. Si cambian los límites del mapa, copia `scale`, `tx` y `ty`
que imprime el script en `web/src/Domain/MapProjection.php`, y en `game_grid.py` y `game_roads.py`.

## Carreteras

Salen de los archivos del juego. Hay que repetirlo cuando ETS2 saque un DLC de mapa o rehaga una zona:

1. `python3 extract_map.py mapas.zip base_map.scs def.scs dlc_east.scs ...` con todos los DLC de mapa instalados
   (`balkan_e`, `balkan_w`, `balt`, `east`, `fr`, `greece`, `iberia`, `it`, `north` y `polar`, que es Nordic Horizons).
2. `python3 game_roads.py mapas.zip` escribe `web/src/Domain/data/roads.php` (rutas) y los dos SVG de carreteras de la web.
   Al cambiarlos, sube el `?v=` de `MapProjection::roads()`.

Islandia va aproximada, con líneas entre ciudades, porque ese DLC no estaba instalado al generarlas.

## Coordenadas

`python3 game_grid.py ciudades.json` (necesita numpy) calcula cómo pasar las coordenadas de ETS2 al mapa y escribe
`web/src/Domain/data/game_grid.php`. La entrada, que no está en el repositorio, lleva la posición real y la del juego de cada
ciudad; las del juego salen de los `CityArea` de `base_map.scs` y de los DLC de mapas.
