# Cliente de escritorio (C#, Windows 10/11)

Un único `ETS2Economy.exe` (.NET Framework 4.8, que ya viene con Windows) con el plugin dentro. La lógica económica está en el servidor.

1. **Cuenta**: el jugador pega un token creado en Configuración > API - Tracker. Se guarda cifrado con su cuenta de Windows (DPAPI). Al conectar envía los DLC instalados (`dlc_*.scs` de la carpeta del juego).
2. **De la web al juego**: sin el CAP, el programa pide pagar la tasa del examen (`POST /api/v1/cap-exam`) antes de dejar jugar, para que la primera entrega sea el examen; si el saldo no llega, deja jugar sin él. «Jugar» abre ETS2 por Steam con `-homedir %LOCALAPPDATA%\ETS2Economy\game`, donde el programa crea un perfil «ETS2 Economy» con los ajustes gráficos del jugador. En Documentos solo lee: los perfiles normales quedan aparte y la protección contra ransomware de Windows no interviene. Sube `info.sii` y `game.sii` de su partida más reciente y escribe la respuesta como partida nueva. Si el jugador guarda encima de la nuestra, la siguiente va a otra carpeta.
3. **Del juego a la web**: «Jugar» pone el [plugin](../plugin) en la carpeta del juego y el plugin se aparta solo al cargarse. No puede quedarse ahí: con el acceso controlado a carpetas de Windows activo, el juego no puede guardar en Documentos si lleva dentro una DLL desconocida. El programa envía cada 5 s lo jugado con ese perfil, que el plugin apunta en `%LOCALAPPDATA%\ETS2Economy\telemetry`. Sin conexión, lo pendiente se envía después.

«Jugar» instala además el [mod](../mod) y lo activa en el perfil de la web. Si el perfil no lo tenía, reescribe `profile.sii` y deja el anterior en `profile.ets2economy.sii`.

## Tracker y tacógrafo

`Tracker.cs` lee cuatro veces por segundo la memoria compartida del plugin y reparte los datos entre la ventana para la segunda pantalla (`TrackerForm`) y el tacógrafo sobre el juego (`OverlayForm`). El primero lo dibuja `Dashboard.cs`; el segundo, `TachoDevice.cs`, como un aparato de cabina con pantalla de puntos, de diseño propio: no usar marcas ni fotos de fabricantes. El overlay es una ventana normal siempre encima que no toma el foco; no se inyecta nada en el juego. En pantalla completa exclusiva no se vería, así que en la copia de `config.cfg` de la web se pone `r_fullscreen_borderless "1"` si estaba en automático.

`Tachograph.cs` aplica los artículos 6 a 8 del Reglamento (CE) 561/2006 y los artículos 4, 5 y 7 de la Directiva 2002/15/CE (periodo nocturno: de 00:00 a 04:00) con el reloj del juego (`game.time`), que ya va a la escala del mapa. Guarda solo la lista de actividades, en `%LOCALAPPDATA%\ETS2Economy\tacografo-<jugador>.json`, y recalcula el resto; si el reloj retrocede es que se cargó una partida anterior y recorta la lista. Las horas jugadas con el programa cerrado se estiman por los kilómetros. Quedan fuera la conducción en equipo, las excepciones del artículo 12 y la prohibición de pasar en la cabina el descanso semanal normal. Las infracciones y el resumen de horas de cada trabajo van al historial de viajes de la web (`TachoLog.cs`), por la misma cola que los eventos del plugin; no tienen multa.

## Versiones

Sube `<Version>` en `ETS2Economy.csproj` con cada cambio del programa o del plugin. El despliegue publica `ETS2Economy-<versión>.exe`. Al abrirse y al pulsar «Jugar», el programa pregunta a `GET /api/v1/client`, descarga la nueva junto a la actual, la abre y la nueva borra la vieja. La API responde 426 a las versiones anteriores a la publicada.

## Límites de esta versión

- Los eventos se guardan y se muestran, pero no liquidan trabajos ni mueven dinero.
- Las ofertas de la bolsa de trabajo aún no se escriben en la partida.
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

Con `ETS2E_TEST_URL`, `ETS2E_TEST_TOKEN`, `ETS2E_TEST_SAVE` (un `game.sii`) y `ETS2E_TEST_TELEMETRY` (un `.jsonl` del plugin) la prueba hace el recorrido completo contra una web local. Para usar el programa con otra web, cambia `Url` en `%LOCALAPPDATA%\ETS2Economy\settings.json`.
