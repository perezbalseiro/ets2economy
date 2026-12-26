# Mod de ETS2

`ets2economy.scs` deja en el juego solo lo que decide la web. Un mod de ETS2 lleva contenido, no programas: ni se conecta a internet ni sabe quién juega. Lo que es de cada jugador (dinero, carnets, trabajo aceptado) va en la partida que prepara el [programa](../client).

| Qué | Cómo |
| --- | --- |
| En el menú solo quedan «Trabajo rápido», «Mercado de transportes», el mapa, la radio y salir. Fuera también el cambio a los modos Autocar y Coche | `def/ui_*` |
| Los trabajos del juego dan 0 v€ y 0 de experiencia. Cancelar o dañar la carga no resta | `def/economy_data.sii` |
| Las cámaras de fuera de la cabina (exterior, aérea, techo, parachoques, rueda y televisión) quedan con un campo de visión de 1 grado, así que no sirven aunque se les vuelva a asignar una tecla. Siguen la interior y la de asomarse por la ventanilla | `def/camera/units/*` |
| Menú sin modo foto, que permite ver el camión desde fuera | `def/ui_index_full_config.sui` |
| Garajes y conductores a 99.999.999, para que no se puedan comprar aunque se llegue a su pantalla | `def/economy_data.sii` |
| Euro mostrado como `v€` | `def/economy_data.sii` |
| Textos que remiten a la web y explican las pausas de 15, 30 y 45 minutos | `locale/*/local.override.sii` |

«Trabajo rápido» y «Mercado de transportes» se quedan. Por el primero se coge el trabajo aceptado en la web con un camión de la empresa, y la primera entrega que exige ETS2; por el segundo, el trabajo de la web con el camión propio.

## Lo que un mod no puede cambiar

- La pantalla de descanso salta horas enteras; ese paso está en el ejecutable del juego. Las pausas cortas se hacen paradas, y las cuenta el tacógrafo.
- Los retrovisores en pantalla, el navegador emergente y las demás ventanas se quitan desde el programa (`client/src/DrivingAids.cs`): sus pantallas están en `base.scs`.
- Las pantallas que se abren al llegar conduciendo (concesionario, agencia de empleo, compra de garajes) no son cosa del mod: las cierra la web en la partida, en `screen_access_list` (`SaveState::LOCKED_SCREENS`). El taller sigue abierto para no dejar tirado a quien se averíe; lo que se haga ahí no llega a la web.
- Combustible, peajes, reparaciones y multas restan dinero en el juego. Las multas no se ponen a 0 para que el juego siga avisando de ellas: salen en el registro de cada viaje.

## Compilar y comprobar

```bash
python3 mod/build.py                                  # mod/build/ets2economy.scs y mod/build/workshop/
python3 mod/check.py <def extraído> <locale extraído>  # con cada versión nueva de ETS2 (ver tools/vehicles/README.md)
```

`build.py` comprueba que las entradas del zip no lleven marcas de Unix: ETS2 las rechaza con `[zipfs] Failed to process incompatible zip entry` en `game.log.txt` y el mod queda activo pero vacío.

Los ficheros de `def/` sustituyen enteros a los del juego. Si `check.py` avisa de que SCS ha añadido campos, hay que rehacerlos sobre los nuevos y cambiar `compatible_versions` en `manifest.sii`.

## Instalación

El programa lleva el `.scs` dentro. Al pulsar «Jugar» lo copia a la carpeta de mods de su `-homedir` y lo activa en el perfil de la web (`client/src/GameMod.cs`). Los perfiles normales no lo ven.

Para el Workshop, `mod/build/workshop/` es la carpeta que pide SCS Workshop Uploader y `mod/art/workshop_640x360.jpg` la imagen. Quien se suscriba sin el programa dejaría de ganar dinero en su perfil; la descripción lo avisa.
