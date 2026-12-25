# Cargas y empresas de ETS2

`build.py` genera `web/src/Game/data/freight.php` y las filas de `cargo_types` de una migración a partir de los ficheros del juego. Con
esos datos la bolsa de trabajo solo ofrece cargas, empresas y remolques que existen en ETS2, y la web puede escribir el trabajo
aceptado en la partida.

    python3 build.py <carpeta def extraída de def.scs> <locale es_es/localization.sui> <locale en_gb/localization.sui> <game.sii en texto>...

Los `.scs` se leen con `../vehicles/hashfs.py`. Los guardados, ya descifrados a texto, dan las empresas de cada ciudad y ejemplos
reales de remolque y unidades. Solo se usan remolques del juego base (`trailer_def.scs.*`), para que valgan sin DLC de remolques.
