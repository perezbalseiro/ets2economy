# Cliente de escritorio (C#, .NET, Windows) — pendiente

Programa ligero; toda la lógica económica está en el servidor.

1. **Vincular**: el jugador inicia sesión una vez y el cliente guarda un token (`POST /api/v1/client-tokens`).
2. **Perfil**: crea el perfil del juego web en `Documents\Euro Truck Simulator 2\profiles\<nombre en hex>` (carpeta local, no `steam_profiles`, para que la nube de Steam no lo pise) a partir de una plantilla por versión del juego.
3. **Antes de jugar**: sube `info.sii` y el último `game.sii`, recibe el guardado con el estado de la web y lo escribe como `save/web/game.sii`.
4. **Configuración**: asegura `g_save_format "2"` en `config.cfg` y que el mod del juego web esté activo.
5. **Durante el viaje**: lee la telemetría del plugin y la envía en lotes a `POST /api/v1/telemetry`.
