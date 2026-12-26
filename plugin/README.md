# Plugin de telemetría (C++)

`ets2economy.dll` va en `Euro Truck Simulator 2\bin\win_x64\plugins`; el cliente la copia al pulsar «Jugar» y ella misma se renombra a `.off` al cargarse (motivo en `client/README.md`). Usa el SDK oficial de SCS (cabeceras en `sdk/`, licencia MIT). La telemetría es de solo lectura; el dispositivo de entrada solo tiene dos botones, guardado rápido y carga rápida, que pulsa cuando el cliente activa `Local\ETS2EconomySave` o `Local\ETS2EconomyLoad`. La petición caduca a los 2 s y con un trabajo en marcha no se carga nunca. No accede a la red.

Si el cliente se cierra con la partida de la web abierta, el plugin lo nota porque desaparece su mutex, avisa sobre el juego y a los 3 minutos pide un guardado rápido y cierra ETS2 como el aspa de su ventana. Con otro perfil no hace nada. `cierre.dll` es el mismo plugin con menos espera, para probarlo: `host.exe cierre.dll -homedir <carpeta nueva> cierre`.

Escribe un fichero por sesión en `%LOCALAPPDATA%\ETS2Economy\telemetry`, con una línea JSON por evento y el perfil con el que se juega (el SDK no lo da; se lee de `game.log.txt`). El perfil va vacío, y el cliente no envía nada, si el juego no se abrió con la carpeta de la web (`-homedir`):

- `sample` cada 5 s: velocidad, posición, cuentakilómetros, combustible, daño de la carga, desgaste de cada pieza, camión, matrículas (la web reconoce con ellas los vehículos del jugador) y trabajo.
- `job_started`, `job_delivered`, `job_cancelled`, `fine`, `tollgate`, `ferry`, `train`, con los atributos del SDK.

Para el tracker del cliente deja además el estado actual, diez veces por segundo, en la memoria compartida `Local\ETS2EconomyLive`: un contador (impar mientras escribe), el tamaño y un JSON en UTF-8. Desaparece al cerrar el juego.

`build.sh` lo compila con MinGW-w64, junto con `host.exe`, que hace de juego y simula un porte: `host.exe ets2economy.dll -homedir <carpeta nueva>`.
