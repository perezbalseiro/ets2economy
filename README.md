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
| Panel del jugador: registro, resumen, bolsa de trabajos, viajes en transporte público, carnets, libro de cuentas, tokens del cliente | `web/src/Domain`, `web/templates/pages/panel` | Hecho |
| Cliente de escritorio (C#) | `client/` | Primera versión: lleva dinero y carnets a la partida y envía el viaje a la web |
| Plugin de telemetría (C++) | `plugin/` | Primera versión |

## Requisitos

- PHP 8.2+ con `openssl`, `zlib`, `pdo_mysql`, `mbstring`
- MySQL 8. MariaDB no sirve: no admite `LAG` con valor por defecto (migración 0022)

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

## Tests

```bash
php web/tests/run.php
```

`web/tests/smoke.php` aplica las migraciones en una base de datos vacía, da de alta a un jugador y abre todas las páginas y la API. Necesita un MySQL 8 con la base de datos recién creada; GitHub Actions la pasa en cada PR.

## Herramienta: guardado a texto

```bash
php web/bin/sii2txt.php ruta/a/game.sii salida.txt
```

## API v1

| Método y ruta | Autenticación | Qué hace |
| --- | --- | --- |
| `POST /api/v1/register` | ninguna | Crea cuenta y jugador. JSON: `email`, `password`, `display_name`, `residence_city` |
| `POST /api/v1/client-tokens` | email + contraseña en JSON (+ `otp` si la cuenta tiene 2FA) | Devuelve un token para el cliente de escritorio. Sin `otp` en una cuenta con 2FA: 401 con `"otp_required": true`. Demasiados fallos: 429 |
| `GET /api/v1/me` | `Authorization: Bearer <token>` | Estado que la web impone al perfil. `career` sube en 1 cada vez que el jugador reinicia la cuenta. `cap` vale siempre `owned`: solo lo usan los programas anteriores a la 0.14.0. `job` es el trabajo aceptado y `sync`, la huella de lo que la web impone a la partida. `empty_trip` (`to`, `to_en`) es la ciudad a la que va en vacío con su camión, o null: el viaje termina cuando una muestra de `/telemetry` lo sitúa allí |
| `POST /api/v1/profile/dlcs` | Bearer | JSON `{"files":["dlc_iberia.scs", ...]}`: sustituye los DLC del jugador por los instalados |
| `GET /api/v1/client` | — | Versión publicada del programa: `version`, `file` (en `/downloads/`) y `sha256`. El resto de rutas con Bearer exige esa versión o una posterior en `X-Client-Version`; si no, 426 |
| `POST /api/v1/profile/info` | Bearer | Cuerpo: `info.sii` tal cual. Devuelve en `save_info` la ficha para la partida preparada |
| `POST /api/v1/profile/save` | Bearer | Cuerpo: `game.sii` tal cual. Devuelve el guardado en texto con el dinero y los carnets de la web. 422 si la sede del perfil no es la residencia del jugador. Si la residencia no tiene garaje en ETS2, pasa a serlo la sede elegida en el juego. Vacía las ofertas de carga y escribe solo el trabajo aceptado en la bolsa (`web/src/Game/JobOffers.php`) |
| `GET /api/v1/live/es`, `/live/en` | ninguna | Camiones del mapa en directo: posición, recorrido, ruta que queda y carga. Lo piden la portada y el mapa cada 10 s. Un camión sin muestras desde hace 60 s sale apagado, y a las 24 h desaparece |
| `POST /api/v1/telemetry` | Bearer | Los eventos y las muestras montan el historial de viajes (`web/src/Domain/Trips.php`). `tacho_infringement` lleva `code`, `text_es` y `text_en`; `tacho_summary`, `drive_min`, `work_min`, `rest_min` e `infringements` del trabajo. JSON `{"events":[{"type","game_time","data","uid"?}]}`, hasta 500 por lote. `uid` evita duplicados al reintentar. De las muestras (`sample`) solo se guardan la última y el recorrido del porte en curso. Cada `job_delivered` suma sus km a la experiencia del conductor, de la que salen los carnets. La `job_delivered` que coincide en carga y ciudades con el trabajo aceptado lo liquida con el importe de la web. Responde también `sync` |

`/profile/info`, `/profile/save` y `/telemetry` admiten la cabecera `X-Career` con la carrera de la partida. Si no es la actual, responden 409 con `"code": "career_changed"` y no guardan nada.

Los ficheros se envían con `Content-Type: application/octet-stream` y se admiten con `Content-Encoding: gzip`.

## Seguridad

- **Contraseñas**: Argon2id (bcrypt si el PHP no lo trae), rehash automático al entrar. Mínimo 10 caracteres, máximo 200; se rechazan las comunes, las triviales, las que contienen el nombre o el correo y las filtradas (Have I Been Pwned por k-anonimato, `pwned_check`).
- **Fuerza bruta**: 5 fallos por cuenta y 20 por IP cada 15 minutos (los códigos 2FA cuentan); registro 5 por IP y hora; recuperación 3 por cuenta y hora. Mismo mensaje y mismo tiempo exista o no el correo.
- **Verificación en dos pasos** (`web/src/Security`): TOTP RFC 6238 compatible con Google Authenticator, QR generado en el servidor, secreto cifrado con AES-256-GCM y `app_key`, un código no sirve dos veces, 10 códigos de recuperación de un solo uso (se guarda su HMAC). Activar, desactivar y regenerar piden contraseña (y código).
- **Sesiones**: cookie `__Host-`, HttpOnly, Secure, SameSite=Lax; id nuevo al entrar; caducan a las 8 h sin uso y a los 7 días; cambiar la contraseña o «cerrar las demás sesiones» invalida las del resto de dispositivos. CSRF en todos los formularios.
- **Correo**: verificación del correo, recuperar la contraseña (enlace de 1 h, un solo uso, no se salta el 2FA) y avisos de seguridad. Tokens guardados solo como HMAC.
- **Web**: CSP sin scripts en línea, `frame-ancestors 'none'`, HSTS, nosniff, Permissions-Policy, COOP/CORP; errores solo al log; en `public/` solo se ejecuta `index.php` y en `uploads/` solo se sirven las fotos PNG generadas.
- **Base de datos**: sentencias preparadas reales, sin múltiples sentencias por llamada, utf8mb4 fijado, TLS opcional (`DB_SSL=1`). El MySQL de OVH solo es accesible desde la red interna del hosting.
- Panel > Seguridad muestra la actividad reciente (entradas, fallos, cambios) de la cuenta.

## Decisiones técnicas

- El SDK de SCS es de solo lectura: la web controla el juego editando el guardado y con un mod propio; la telemetría sirve para validar.
- El juego carga guardados en texto, así que el servidor siempre devuelve texto.
- Las cifras que equilibran el juego (qué es un mes, parte del flete del asalariado, gasóleo, multas) están en `web/src/Domain/Economy.php`. `jobs.reward_cents` es el flete; lo cobrado de verdad, `jobs.paid_cents`.
- El dinero solo cambia con asientos de doble entrada (`ledger_*`).
- Préstamos (`web/src/Domain/Loans.php`): interés fijo y cuota constante, con el vehículo como garantía. Las cuotas vencen con el reloj del jugador (`players.game_time_min`) y las cobra `Loans::collect()`, que se llama al recibir telemetría y al abrir cualquier página con la sesión iniciada; con un porte en marcha espera a la entrega. La deuda es el saldo negativo de la cuenta `loan` del jugador.
- Financieras (`web/src/Domain/Lenders.php`): cinco casas alquilan los vehículos del sistema, cada una con su cuota, fianza, permanencia, kilómetros y requisitos. Las condiciones se copian en `rentals.terms` al firmar, así que cambiarlas no toca los contratos en vigor. Los cobros, impagos y devoluciones los lleva `Rentals::settle()`; los contratos sin financiera (garajes, entre jugadores y los antiguos) siguen con las reglas de siempre.
- Tiendas (`web/src/Domain/Dealerships.php`, tabla `dealerships`): concesionarios oficiales por marca y ciudad, y tiendas de segunda mano por ciudad. Todo vehículo se recoge estando en su ciudad o llega en grúa (`$delivery` = `pickup` o `tow`; diez veces el gasóleo). `vehicles.garage_city` es dónde está: el que se conduce va con el jugador y, si este viaja en transporte público, se queda aparcado.
- La Tienda (`web/src/Domain/Store.php`) cambia piezas por otras del catálogo; reparar es cosa del Taller. La compatibilidad (`PartFit.php`) sale de `suitable_for`, que solo guarda el nombre corto de cada unidad, así que se deduce a qué hueco se refiere. Montar una pieza cambia también las que dejan de encajar.
- Hay hasta 50 garajes por ciudad, uno por empresa. `cities.garage_price_cents` es el precio del pequeño (3 plazas) y sigue el de las naves industriales reales; la fórmula está en `web/migrations/0016_precios_garajes.sql`, y la 0031 la deja en el 40 % (200 m² de nave). Al añadir ciudades hay que darles precio, porque el valor por defecto de la columna es el del juego.

## Despliegue (OVH)

Cada push a `main` pasa los tests, genera `config/config.php` desde los secretos, sube `web/` por FTP a `./proyectos/ets2economy/` y aplica las migraciones pendientes llamando a `POST /api/v1/admin/migrate` (protegido con `MIGRATE_TOKEN`).

Secretos de GitHub: `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `MIGRATE_TOKEN` (32 caracteres o más), `APP_KEY` (32 o más, distinto de `MIGRATE_TOKEN`; no cambiarlo una vez en uso porque cifra los secretos 2FA). Opcionales: `MAIL_FROM`, `PWNED_CHECK` (1/0), `DB_SSL`. El subdominio debe tener SSL activo.

### Cambios en la base de datos

Añade un fichero nuevo `web/migrations/NNNN_descripcion.sql` con el siguiente número. Nunca edites una migración ya aplicada: el servidor la rechaza si su contenido cambia.
