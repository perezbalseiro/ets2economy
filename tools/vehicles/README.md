# Catálogo de vehículos desde los ficheros del juego

Genera la migración con todos los camiones, remolques propios, configuraciones de concesionario y piezas/mejoras
(con precio, nivel, tipo y DLC) leyendo los `.scs` de la instalación de ETS2 (formato HashFS v2).

1. Extraer las definiciones de cada archivo (`def.scs`, `locale.scs` y los `dlc_*.scs` de vehículos, remolques,
   tuning y ruedas) a una carpeta: `python3 -I dump_defs.py <fichero.scs> <carpeta>`.
   `locale.scs` no tiene listado en la raíz: hay que copiar a mano `locale/es_es` y `locale/en_gb` (ver `hashfs.py`).
2. `python3 -I build_catalog.py catalog.json` (lee la carpeta `ROOT` del script) → JSON con modelos, piezas,
   configuraciones de concesionario y ruedas comunes.
3. `python3 -I make_sql.py catalog.json ../../web/migrations/NNNN_catalogo_vehiculos.sql`.

Para llevar los vehículos a la partida, con la misma carpeta en `ETS2_DEFS`: `python3 -I game_trucks.py ../../web/src/Game/data/trucks`
y `python3 -I game_trailers.py ../../web/src/Game/data/trailers`. Hacen falta todos los DLC de pinturas, ruedas y remolques del
catálogo: si falta uno, sus pinturas se escribirían con un nombre que el juego no tiene.

Notas
- `city103.py` es CityHash64 v1.0.3, el que usa SCS para las rutas de HashFS (el paquete `cityhash` de PyPI es v1.1 y no sirve).
- Los nombres comerciales de modelos y remolques están en `make_sql.py` (las claves de marca/serie no vienen en `locale.scs`).
- Precios: los del juego en euros, que ya son cercanos a los reales (tractora nueva 105.000–330.000 €, semirremolque 30.000–240.000 €).
- Modelos sin configuración de concesionario (descatalogados y eléctricos) reciben una configuración «básica» con la pieza
  más barata compatible de cada hueco principal; los descatalogados solo se venden de segunda mano.
- No se incluyen los DLC que solo añaden pinturas (navidad, banderas, etc.) ni el DLC Coaches (autobuses), que no estaba
  instalado al generar la versión de 2026-12-14: los tres autocares aparecen en el catálogo como pendientes.
