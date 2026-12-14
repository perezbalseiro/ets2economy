# Generador del mapa

`cities.tsv` es la lista de las 388 ciudades de ETS2 (todos los DLC publicados), la misma que carga la migración
`0006_ciudades_completas.sql`. `npm install && npm run build` regenera `europe.svg` con costas, fronteras y una red de
carreteras aproximada (cada ciudad unida a sus vecinas más cercanas por tierra). El SVG tiene 1000 unidades de margen a cada lado (PAD) para llenar pantallas anchas. Si cambian los límites del mapa, copia
`scale`, `tx` y `ty` que imprime el script en `web/src/Domain/MapProjection.php`.
