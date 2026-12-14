# ETS2 Economy

Juego web de gestión de una empresa de transportes sobre **Euro Truck Simulator 2**. La web es la única fuente de verdad: dinero, flota, carnets, garajes y trabajos viven en el servidor, y ETS2 es el simulador de conducción que ejecuta lo que la web decide.

Documento de diseño completo: https://claude.ai/artifact/PjTkzNB4EuE3g2PZfe9UiE

## Estado: fase 1 (plataforma web, alpha abierta)

| Pieza | Carpeta | Estado |
| --- | --- | --- |
| Lector y editor de guardados SII (descifrado ScsC, binario BSII v1-3, texto) | `web/src/Sii` | Hecho y probado con un guardado real de la 1.62 |
| Estado del guardado que impone la web (dinero, carnets, sede) | `web/src/Game` | Hecho |
| Esquema MySQL (cuentas, jugadores, libro contable, garajes únicos, trabajos con tramos, telemetría) | `web/migrations/` | Hecho |
| API PHP v1 | `web/src/Http`, `web/public` | Alta, token del cliente, sincronización de info.sii y game.sii, telemetría |
| Web pública bilingüe (/es/ y /en/): portada, guía del juego, ciudades, empresas, mercado. SEO: hreflang, canonical, sitemap dinámico, schema.org | `web/src/Web`, `web/templates`, `web/lang` | Hecho |
| Panel del jugador: registro, resumen, bolsa de trabajos, viajes en transporte público, carnets, libro de cuentas, tokens del cliente | `web/src/Domain`, `web/templates/pages/panel` | Hecho (entregas simuladas en la alpha) |
| Cliente de escritorio (C#) | `client/` | Diseño; pendiente |
| Plugin de telemetría | `plugin/` | Diseño; pendiente |

## Requisitos

- PHP 8.2+ con `openssl`, `zlib`, `pdo_mysql`, `mbstring`
- MySQL 8 o MariaDB 10.6+

## Puesta en marcha (local)

```bash
mysql -e "CREATE DATABASE ets2e CHARACTER SET utf8mb4"
cp web/config/config.example.php web/config/config.php   # y ajusta la conexión
php -r 'require "web/src/autoload.php"; $c = require "web/config/config.php";
  print_r((new Ets2Economy\Migrator(Ets2Economy\Db::connect($c["db"]), "web/migrations"))->migrate());'
php -S 127.0.0.1:8080 -t web/public web/public/index.php
```

## Web

- Rutas traducidas en `web/src/Web/Routes.php` (`/es/ciudades` ↔ `/en/cities`). `/` redirige según `Accept-Language`.
- Textos en `web/lang/es.php` y `web/lang/en.php`; los tests comprueban que tengan las mismas claves.
- Zona pública indexable y renderizada en servidor; el panel, el registro y el acceso van con `noindex`.
- `alpha_simulation` en `config.php` permite simular la entrega de un trabajo mientras no existe el cliente de escritorio.

## Tests

```bash
php web/tests/run.php
```

## Herramienta: guardado a texto

```bash
php web/bin/sii2txt.php ruta/a/game.sii salida.txt
```

## API v1

| Método y ruta | Autenticación | Qué hace |
| --- | --- | --- |
| `POST /api/v1/register` | ninguna | Crea cuenta y jugador. JSON: `email`, `password`, `display_name`, `residence_city` |
| `POST /api/v1/client-tokens` | email + contraseña en JSON | Devuelve un token para el cliente de escritorio |
| `GET /api/v1/me` | `Authorization: Bearer <token>` | Estado que la web impone al perfil |
| `POST /api/v1/profile/info` | Bearer | Cuerpo: `info.sii` tal cual. Registra los DLC del jugador |
| `POST /api/v1/profile/save` | Bearer | Cuerpo: `game.sii` tal cual. Devuelve el guardado en texto con el estado de la web aplicado |
| `POST /api/v1/telemetry` | Bearer | JSON `{"events":[{"type","game_time","data"}]}`, hasta 500 por lote |

Los ficheros se envían con `Content-Type: application/octet-stream`.

## Decisiones técnicas

- El SDK de SCS es de solo lectura: la web controla el juego editando el guardado y con un mod propio; la telemetría sirve para validar.
- El juego carga guardados en texto, así que el servidor siempre devuelve texto. El cliente configurará `g_save_format "2"` para que el juego también guarde en texto.
- El dinero solo cambia con asientos de doble entrada (`ledger_*`).
- Cada garaje existe una vez en todo el servidor: la clave primaria de `garages` es la ciudad.

## Despliegue (OVH)

Cada push a `main` pasa los tests, genera `config/config.php` desde los secretos, sube `web/` por FTP a `./proyectos/ets2economy/` y aplica las migraciones pendientes llamando a `POST /api/v1/admin/migrate` (protegido con `MIGRATE_TOKEN`).

Secretos de GitHub: `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `MIGRATE_TOKEN` (32 caracteres o más). El subdominio debe tener SSL activo.

### Cambios en la base de datos

Añade un fichero nuevo `web/migrations/NNNN_descripcion.sql` con el siguiente número. Nunca edites una migración ya aplicada: el servidor la rechaza si su contenido cambia.
