# Cliente de escritorio (C#, Windows 10/11)

Un único `ETS2Economy.exe` (.NET Framework 4.8, que ya viene con Windows) con el plugin dentro. La lógica económica está en el servidor.

1. **Cuenta**: el jugador pega un token creado en Configuración > API - Tracker. Se guarda cifrado con su cuenta de Windows (DPAPI).
2. **De la web al juego**: sube `info.sii` y `game.sii` de la partida más reciente del perfil elegido y escribe la respuesta como partida nueva, «ETS2 Economy». Nunca modifica otras partidas ni perfiles de la nube de Steam; si el jugador guarda encima de la nuestra, la siguiente va a otra carpeta.
3. **Del juego a la web**: instala el [plugin](../plugin) y envía cada 5 s lo que este apunta en `%LOCALAPPDATA%\ETS2Economy\telemetry`. Sin conexión, lo pendiente se envía después.

## Límites de esta versión

- Los eventos se guardan y se muestran, pero no liquidan trabajos ni mueven dinero.
- Las ofertas de la bolsa de trabajo aún no se escriben en la partida.
- El jugador crea el perfil a mano, con la sede en su ciudad de residencia de la web.
- El SDK no dice qué perfil se está jugando: si se juega con otro, hay que desactivar el envío.

## Compilar y probar (Linux)

```bash
sudo apt install g++-mingw-w64-x86-64 dotnet-sdk-8.0 mono-runtime libmono-system-web-extensions4.0-cil
plugin/build.sh
dotnet build -c Release client/ETS2Economy.csproj -o out/app
dotnet build -c Release client/test/Test.csproj -o out/test && mono out/test/Test.exe
```

Con `ETS2E_TEST_URL`, `ETS2E_TEST_TOKEN`, `ETS2E_TEST_SAVE` (un `game.sii`) y `ETS2E_TEST_TELEMETRY` (un `.jsonl` del plugin) la prueba hace el recorrido completo contra una web local. Para usar el programa con otra web, cambia `Url` en `%LOCALAPPDATA%\ETS2Economy\settings.json`.
