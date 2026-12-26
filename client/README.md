# Cliente de escritorio (C#, Windows 10/11)

Un único `ETS2Economy.exe` (.NET Framework 4.8, que ya viene con Windows) con el plugin dentro. La lógica económica está en el servidor.

1. **Cuenta**: el jugador pega un token creado en Configuración > API - Tracker. Se guarda cifrado con su cuenta de Windows (DPAPI). Al conectar envía los DLC instalados (`dlc_*.scs` de la carpeta del juego).
2. **De la web al juego**: A ETS2 solo se entra para conducir: `DriveRule` compara el juego con el permiso de `/api/v1/me` (`intro`, `job`, `empty_trip`) y, tras entregar, sin nada que conducir o a los 2 minutos al volante sin el trabajo de la web, `GameSync` espera al guardado y cierra el juego. «Jugar» abre ETS2 por Steam con `-homedir %LOCALAPPDATA%\ETS2Economy\game`, donde el programa crea un perfil «ETS2 Economy» con los ajustes gráficos del jugador. En Documentos solo lee: los perfiles normales quedan aparte y la protección contra ransomware de Windows no interviene. Sube `info.sii` y `game.sii` de su partida más reciente y escribe la respuesta como partida nueva. Si el jugador guarda encima de la nuestra, la siguiente va a otra carpeta.
3. **Del juego a la web**: «Jugar» pone el [plugin](../plugin) en la carpeta del juego y el plugin se aparta solo al cargarse. No puede quedarse ahí: con el acceso controlado a carpetas de Windows activo, el juego no puede guardar en Documentos si lleva dentro una DLL desconocida. El programa envía cada 5 s lo jugado con ese perfil, que el plugin apunta en `%LOCALAPPDATA%\ETS2Economy\telemetry`. Sin conexión, lo pendiente se envía después.

«Jugar» instala además el [mod](../mod) y lo activa en el perfil de la web. Si el perfil no lo tenía, reescribe `profile.sii` y deja el anterior en `profile.ets2economy.sii`.

## Sin ayudas de conducción

Al pulsar «Jugar», `DrivingAids.cs` quita en el perfil de la web los retrovisores en pantalla, los paneles (navegador emergente, trabajo, daños…), los consejos y el aparcamiento automático (`config.cfg`), y deja sin tecla esas funciones, el modo foto y las cámaras de fuera de la cabina (`controls.sii`). Solo cambia líneas que ya existen: en un perfil recién creado el juego aún no ha escrito esos ficheros, así que hace efecto a partir de la segunda vez. Las notificaciones se dejan porque avisan de las multas.

ETS2 no dice qué cámara o qué paneles hay en pantalla ni relee esos ficheros mientras está abierto. Si el jugador reactiva algo, el programa lo ve cuando ETS2 lo guarda, avisa en la ventana y en el tacógrafo, y lo quita con el siguiente «Jugar». Las vistas exteriores no sirven ni así, por el [mod](../mod).

## Poner el juego al día sin cerrarlo

ETS2 no deja cambiar el dinero ni los trabajos en memoria, así que `GameSync.cs` lo hace con sus guardados. La web da en `sync` una huella de lo que impone a la partida; si no coincide con la de la última que se preparó (`ets2economy.sync`, en el perfil) o acaba de terminar un trabajo:

1. Espera a que no haya trabajo en curso y el camión esté parado.
2. Toma un guardado posterior a lo último conducido. ETS2 guarda solo tras cada entrega; además, el programa pide un guardado rápido.
3. Lo pasa por la web, lo escribe como partida de la web y en `save/quicksave`, y pide una carga rápida.
4. Busca `Loading save.` en `game.log.txt`. Si no aparece en 12 s, pide al jugador que la cargue él en «Cargar partida».

Las pulsaciones las da el plugin, con el dispositivo de entrada del SDK. **Sin probar todavía en el juego real**: si ETS2 atiende a esos botones en el menú que sale tras un trabajo rápido.

## Tracker y tacógrafo

`Tracker.cs` lee cuatro veces por segundo la memoria compartida del plugin y avisa a la ventana del programa (`TrackerView`, siempre visible) y al tacógrafo sobre el juego (`OverlayForm`), que abre al empezar cada trabajo y cierra al salir al menú tras terminarlo: juego en pausa y sin camión, o 10 s en pausa si el camión es propio. El primero lo dibuja `Dashboard.cs`; el segundo, `TachoDevice.cs`, como un aparato de cabina con pantalla de puntos, de diseño propio: no usar marcas ni fotos de fabricantes. El overlay es una ventana normal siempre encima que no toma el foco; no se inyecta nada en el juego. En pantalla completa exclusiva no se vería, así que en la copia de `config.cfg` de la web se pone `r_fullscreen_borderless "1"` si estaba en automático.

`Guide.cs` decide la instrucción de cada momento: la ventana la enseña mientras vale y `GuideForm.cs`, unos segundos sobre el juego (en el centro al conducir; arriba en los menús, porque ETS2 abre sus ventanas en el centro), con una ventana que deja pasar los clics. Si cambia cómo se juega (menús, recarga de la partida), cambia también esos textos y el manual.

`Tachograph.cs` aplica los artículos 6 a 8 del Reglamento (CE) 561/2006 y los artículos 4, 5 y 7 de la Directiva 2002/15/CE (periodo nocturno: de 00:00 a 04:00) con el reloj del juego (`game.time`), que ya va a la escala del mapa. Guarda solo la lista de actividades, en `%LOCALAPPDATA%\ETS2Economy\tacografo-<jugador>.json`, y recalcula el resto; si el reloj retrocede es que se cargó una partida anterior y recorta la lista. Las horas jugadas con el programa cerrado se estiman por los kilómetros. Quedan fuera la conducción en equipo, las excepciones del artículo 12 y la prohibición de pasar en la cabina el descanso semanal normal. Las infracciones y el resumen de horas de cada trabajo van al historial de viajes de la web (`TachoLog.cs`), por la misma cola que los eventos del plugin; no tienen multa.

## Versiones

Sube `<Version>` en `ETS2Economy.csproj` con cada cambio del programa o del plugin. El despliegue publica `ETS2Economy-<versión>.exe`. Al abrirse y al pulsar «Jugar», el programa pregunta a `GET /api/v1/client`, descarga la nueva junto a la actual, la abre y la nueva borra la vieja. La API responde 426 a las versiones anteriores a la publicada.

## Límites de esta versión

- Solo mueven dinero en la web el trabajo de introducción y las entregas de trabajos de la bolsa. Las multas, el combustible y los peajes se guardan, pero no se cobran.
- El camión y el remolque que se conducen en la web y los garajes se escriben en la partida (`Game/OwnedVehicles.php` y `OwnedGarages.php`), y los comprados en el juego se quitan. Los trabajos de la bolsa llevan siempre el remolque de la empresa: en ETS2 los de remolque propio salen de «Mercado de mercancías», cuyas ofertas genera el juego y no se pueden escribir.
- La partida inicial (`src/start_game.sii.txt`) es mínima y se salta la creación de partida del juego (`new_game: false`). Lleva un garaje de una plaza en la sede porque ETS2 no admite que falte («Economy reset - missing HQ garage»): para la web es cedido, no del jugador.
- Si `career` de `GET /api/v1/me` cambia (cuenta reiniciada), el programa aparta el perfil anterior en `ets2economy_old`, descarta su telemetría pendiente y crea otro. Si no llega, vale 0. Lo envía en `X-Career` para que un viaje de la partida anterior no cuente en la nueva.

## Compilar y probar (Linux)

```bash
python3 mod/build.py
sudo apt install g++-mingw-w64-x86-64 dotnet-sdk-8.0 mono-runtime libmono-system-web-extensions4.0-cil
plugin/build.sh
dotnet build -c Release client/ETS2Economy.csproj -o out/app
dotnet build -c Release client/test/Test.csproj -o out/test && mono out/test/Test.exe
```

Con `ETS2E_TEST_URL`, `ETS2E_TEST_TOKEN`, `ETS2E_TEST_SAVE` (un `game.sii`) y `ETS2E_TEST_TELEMETRY` (un `.jsonl` del plugin) la prueba hace el recorrido completo contra una web local. Con `ETS2E_TEST_REAL` (un `game.sii` con empresas) y `ETS2E_TEST_JOB` (un script PHP que acepta un trabajo y escribe `carga|origen|destino|importe`) comprueba también un trabajo de la bolsa, de la oferta al cobro. Para usar el programa con otra web, cambia `Url` en `%LOCALAPPDATA%\ETS2Economy\settings.json`.
