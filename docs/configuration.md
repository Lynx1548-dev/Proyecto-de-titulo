# 12–13. Integraciones externas, configuración y variables de entorno

[← Volver al índice](ARCHITECTURE.md)

## 12. Integraciones externas

La aplicación **no consume APIs de terceros**: no hay llamadas `Http::`, Guzzle ni cURL en `app/` o `routes/`, ni pasarelas de pago, webhooks entrantes o salientes, ni SDKs de nube (`composer.lock` no incluye `aws/aws-sdk-php`, `league/flysystem-aws-s3-v3`, `symfony/postmark-mailer`, `resend/resend-laravel` ni `predis/predis`).

| Integración | Para qué | Configuración | Clases / archivos que la usan |
| --- | --- | --- | --- |
| **PostgreSQL** | Datos, sesiones, caché, cola y notificaciones | `DB_*`, `config/database.php` | Toda la aplicación |
| **Binarios `pg_dump` / `pg_restore`** | Respaldos y ensayos de restauración | `BACKUP_PG_BIN` (opcional; si falta, se buscan en el `PATH` o, en Windows, en `Program Files/PostgreSQL/*/bin`), `BACKUP_PATH`, `RESTORE_DB_*` | `app/Services/DatabaseBackup.php` (vía `Illuminate\Support\Facades\Process`, timeout 1800 s, credenciales por variables `PG*`) |
| **Transporte de correo** | Correos a clientes y recuperación de contraseña | `MAIL_MAILER` (`log` por defecto; `smtp` disponible), `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_*`, `config/mail.php` | `app/Mail/*`, notificación `ResetPassword` de Filament. ⚠️ Por confirmar el proveedor de producción (`DEPLOYMENT.md` local lo deja pendiente). |
| **Almacenamiento de archivos** | Fotos de vehículos | Disco `public` (`storage/app/public`, URL `APP_URL/storage`); `php artisan storage:link` | `VehicleForm` (`FileUpload`), `VehicleCatalogController::serializeVehicle()`, `VehicleResource::rejectConcurrentLicensePlate()` |
| **S3** | No se usa | `AWS_*` en `.env.example` y disco `s3` en `config/filesystems.php`, pero falta el adaptador de Flysystem | — |
| **Bunny Fonts** (CDN) | Fuente Figtree del sitio público | `<link href="https://fonts.bunny.net/...">` en `resources/views/app.blade.php` | Vista raíz de Inertia |
| **GitHub Actions** | CI | `.github/workflows/laravel-ci.yml` | — |
| **SonarQube** (local) | Análisis estático | `sonar-project.properties`, `sonarqube-local.sh`, `.sonarqube.local.env` (no versionado) | — |
| **Laravel Boost / MCP** (dev) | Herramientas para agentes de IA | `.mcp.json`, `boost.json` | `POST /_boost/browser-logs` |

`config/services.php` mantiene las entradas del esqueleto (Postmark, Resend, SES, Slack), sin paquetes ni uso.

---

## 13. Configuración y variables de entorno

Plantilla: `.env.example`. "Obligatoria" significa que la aplicación no funciona o se comporta de forma insegura sin un valor correcto en ese entorno.

### Aplicación

| Variable | Para qué sirve | Obligatoria | Valor de ejemplo |
| --- | --- | --- | --- |
| `APP_NAME` | Nombre en títulos, correos, cookie de sesión y prefijo de caché | Sí | `Rentacar` |
| `APP_ENV` | Entorno (`local`, `testing`, `production`). `UsabilityTestSeeder` lo comprueba. | Sí | `local` |
| `APP_KEY` | Cifrado de cookies y sesiones, y firma de URLs (enlaces de solicitud) | Sí | *(generada con `php artisan key:generate`)* |
| `APP_DEBUG` | Detalle de errores | Sí (`false` en producción) | `true` |
| `APP_URL` | URL base: enlaces firmados, URLs del disco `public`, dominio EHLO del correo | Sí | `http://localhost:8000` |
| `APP_LOCALE` | Idioma (`lang/es*`) | Sí | `es` |
| `APP_FALLBACK_LOCALE` | Idioma de respaldo | No | `en` |
| `APP_FAKER_LOCALE` | Locale de Faker | No | `en_US` |
| `APP_MAINTENANCE_DRIVER` / `APP_MAINTENANCE_STORE` | Modo mantenimiento | No | `file` |
| `PHP_CLI_SERVER_WORKERS` | Workers de `artisan serve` | No | `4` (comentado) |
| `BCRYPT_ROUNDS` | Costo de bcrypt | No | `12` |
| `VITE_APP_NAME` | Sufijo del título en React (se lee **al compilar**) | Recomendable | `"${APP_NAME}"` |
| `ASSET_URL` | Si existe, su hash es la versión de Inertia | No | *(sin definir)* |

La zona horaria **no es configurable por entorno**: `config/app.php` fija `timezone = 'UTC'` y `business_timezone = 'America/Santiago'`.

### Logs

| Variable | Para qué sirve | Obligatoria | Ejemplo |
| --- | --- | --- | --- |
| `LOG_CHANNEL` | Canal de logs | No | `stack` |
| `LOG_STACK` | Canales del stack | No | `single` |
| `LOG_DEPRECATIONS_CHANNEL` | Avisos de deprecación | No | `null` |
| `LOG_LEVEL` | Nivel mínimo | No | `debug` |

### Base de datos y respaldos

| Variable | Para qué sirve | Obligatoria | Ejemplo |
| --- | --- | --- | --- |
| `DB_CONNECTION` | Driver. Debe ser `pgsql`. | Sí | `pgsql` |
| `DB_HOST`, `DB_PORT` | Servidor | Sí | `127.0.0.1`, `5432` |
| `DB_DATABASE` | Base de la aplicación (debe existir) | Sí | `rentacar_local` |
| `DB_USERNAME`, `DB_PASSWORD` | Credenciales | Sí | `postgres`, *(vacío)* |
| `DB_URL` | Alternativa a los campos anteriores (`DatabaseBackup` la soporta) | No | *(sin definir)* |
| `BACKUP_PATH` | Directorio privado de respaldos. Por defecto `storage/app/private/database-backups`. Nunca debe apuntar a `public/`. | No (recomendable en producción) | *(vacío → valor por defecto)* |
| `BACKUP_PG_BIN` | Directorio de `pg_dump`/`pg_restore` | No | *(vacío → se buscan en el `PATH`)* |
| `RESTORE_DB_HOST`, `RESTORE_DB_PORT`, `RESTORE_DB_DATABASE`, `RESTORE_DB_USERNAME`, `RESTORE_DB_PASSWORD` | Base aislada **vacía** y distinta de la de la aplicación, para `db:backup:restore` | Solo para restaurar | *(vacío)*, `5432`, *(vacío)*, *(vacío)*, *(vacío)* |
| `RESTORE_DB_SSLMODE` | SSL de la conexión de restauración (solo en `config/database.php`) | No | `prefer` |

### Sesión, caché, cola y archivos

| Variable | Para qué sirve | Obligatoria | Ejemplo |
| --- | --- | --- | --- |
| `SESSION_DRIVER` | Debe ser `database` para que `SessionRevoker` funcione | Sí | `database` |
| `SESSION_LIFETIME` | Minutos de inactividad (servidor y script del panel) | Sí | `15` |
| `SESSION_ENCRYPT` | Cifrar el payload | No | `false` |
| `SESSION_PATH`, `SESSION_DOMAIN` | Alcance de la cookie | No | `/`, `null` |
| `SESSION_SECURE_COOKIE` | Cookie solo por HTTPS (no está en `.env.example`) | Sí en producción con HTTPS | `true` |
| `SESSION_SAME_SITE`, `SESSION_HTTP_ONLY`, `SESSION_COOKIE` | Atributos de la cookie (no están en `.env.example`) | No | `lax`, `true`, *(derivado de `APP_NAME`)* |
| `CACHE_STORE` | Caché y locks del scheduler | No | `database` |
| `CACHE_PREFIX` | Prefijo de caché | No | *(comentado)* |
| `QUEUE_CONNECTION` | Cola de correos | Sí | `database` |
| `FILESYSTEM_DISK` | Disco por defecto (las fotos usan `public` explícitamente) | No | `local` |
| `BROADCAST_CONNECTION` | Sin uso | No | `log` |
| `MEMCACHED_HOST`, `REDIS_CLIENT`, `REDIS_HOST`, `REDIS_PASSWORD`, `REDIS_PORT` | Plantilla del esqueleto; sin uso | No | `127.0.0.1`, `phpredis`, … |

### Correo

| Variable | Para qué sirve | Obligatoria | Ejemplo |
| --- | --- | --- | --- |
| `MAIL_MAILER` | Transporte (`log` no entrega) | Sí en producción | `log` |
| `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | SMTP | Con `smtp` | `null`, `127.0.0.1`, `2525`, `null`, `null` |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Remitente | Sí en producción | `"hello@example.com"`, `"${APP_NAME}"` |

### AWS (sin uso)

`AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION` (`us-east-1`), `AWS_BUCKET`, `AWS_USE_PATH_STYLE_ENDPOINT` (`false`): vienen del esqueleto; ver §12.

### Pruebas aisladas (`run-isolated-php-tests.sh`)

| Variable | Para qué sirve | Obligatoria | Ejemplo |
| --- | --- | --- | --- |
| `RENTACAR_PHP_IMAGE_ARCHIVE`, `RENTACAR_PHP_IMAGE_SHA256`, `RENTACAR_PHP_IMAGE_REF`, `RENTACAR_PHP_IMAGE_SOURCE` | Imagen PHP exportada y verificada | Sí para la suite PHP | `rentacar/php-tests:8.5` (ref) |
| `RENTACAR_POSTGRES_IMAGE_ARCHIVE`, `RENTACAR_POSTGRES_IMAGE_SHA256`, `RENTACAR_POSTGRES_IMAGE_REF`, `RENTACAR_POSTGRES_IMAGE_SOURCE` | Imagen PostgreSQL | Ídem | `postgres:17` (ref) |
| `RENTACAR_RUN_JS_TESTS` | Ejecutar también las pruebas JS y el build | No | `true` |

`phpunit.xml` fuerza su propio entorno de pruebas: `APP_ENV=testing`, `DB_CONNECTION=pgsql`, `DB_USERNAME=rentacar_testing`, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`, `MAIL_MAILER=array`, `BCRYPT_ROUNDS=4` y un `APP_KEY` fijo.
