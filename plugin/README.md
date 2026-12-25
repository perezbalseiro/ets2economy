# Plugin de telemetría (C++)

`ets2economy.dll` va en `Euro Truck Simulator 2\bin\win_x64\plugins`; lo copia el cliente. Usa el SDK oficial de SCS (cabeceras en `sdk/`, licencia MIT), que es de solo lectura, y no accede a la red.

Escribe un fichero por sesión en `%LOCALAPPDATA%\ETS2Economy\telemetry`, con una línea JSON por evento y el perfil con el que se juega (el SDK no lo da; se lee de `game.log.txt`):

- `sample` cada 5 s: velocidad, posición, cuentakilómetros, combustible, daño de la carga, camión y trabajo.
- `job_started`, `job_delivered`, `job_cancelled`, `fine`, `tollgate`, `ferry`, `train`, con los atributos del SDK.

`build.sh` lo compila con MinGW-w64, junto con `host.exe`, que hace de juego y simula un porte.
