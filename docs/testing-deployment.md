# 14. Testing, build y despliegue

[← Volver al índice](ARCHITECTURE.md)

## 14.1 Pruebas PHP (PHPUnit 12)

- **Framework:** PHPUnit 12.5 (no Pest). Suites `Unit` (`tests/Unit`) y `Feature` (`tests/Feature`) en `phpunit.xml`. La cobertura incluye `app/`.
- **Base de datos:** PostgreSQL real. 15 archivos usan `RefreshDatabase` y 2 usan `DatabaseMigrations`. `tests/TestCase.php` llama a `withoutVite()` y **se niega a arrancar** si no está en `testing` con `pgsql`, con el rol `rentacar_testing`, la base `rentacar_testing_<32 hex>` indicada en `RENTACAR_TEST_DATABASE` y la identidad `127.0.0.1:5432`, o si el rol puede conectarse a la base `rentacar`. Esto evita que las pruebas borren una base local o de producción.
- **Por eso `php artisan test` no funciona directamente**: hay que usar el lanzador aislado.

### Lanzador aislado `run-isolated-php-tests.sh`

1. Exige Docker CLI y, en macOS, **Colima** (crea un perfil efímero con la arquitectura del host). En Linux solo corre dentro de GitHub Actions.
2. Carga dos imágenes desde archivos `.tar`, verificando su SHA-256 (`RENTACAR_*_IMAGE_*`): PHP 8.5 con `gd` (WebP), `intl`, `pcntl`, `pdo_pgsql` y `posix` (`.github/ci/php-tests.Dockerfile`), y `postgres:17`.
3. Copia el código a un directorio temporal (`rsync`, sin cachés), crea el rol `rentacar_testing` (sin superusuario) y la base `rentacar_testing_<run_id>`, y comprueba que el guard de `TestCase` rechace configuraciones incorrectas.
4. Ejecuta PHPUnit con las rutas recibidas. Con `RENTACAR_RUN_JS_TESTS=true` ejecuta además `npm test` y `npm run build`.

```bash
bash ./run-isolated-php-tests.sh tests                                   # Suite PHP completa
bash ./run-isolated-php-tests.sh tests/Feature/VehicleCatalogTest.php    # Un archivo
RENTACAR_RUN_JS_TESTS=true bash ./run-isolated-php-tests.sh tests        # PHP + JS + build
composer test                                                            # Lanzador + npm run test
```

### Qué cubren

| Archivo | Pruebas | Cobertura principal |
| --- | --- | --- |
| `tests/Feature/VehicleCatalogTest.php` | 112 | Catálogo público, filtros, paginación, campos públicos, enlaces firmados, solicitud, validaciones, marcadores, expiraciones y disponibilidad. |
| `tests/Feature/Filament/EditVehicleTest.php` | 32 | Alta y edición de vehículos, fotos (rechazo de SVG y de contenido no imagen), patentes normalizadas, catálogo de versiones y 404 con IDs mal formados. |
| `tests/Feature/Auth/PasswordResetTest.php` | 16 | Recuperación de contraseña uniforme, límites, `user_id` y revocación de sesiones. |
| `tests/Feature/Filament/EmployeesTest.php` | 16 | Alta, edición, búsqueda y desvinculación de empleados; acceso solo de administradores. |
| `tests/Feature/ProfileTest.php` | 16 | Perfil (web y Filament), cambio de correo con contraseña actual. |
| `tests/Feature/ActivityLogTest.php` | 13 | Auditoría, actor histórico, trigger y migraciones. |
| `tests/Feature/Filament/CustomersTest.php` | 10 | Clientes, búsqueda normalizada, RUT único y observaciones. |
| `tests/Feature/DatabaseBackupTest.php` | 10 | Respaldos (creación, fallos, programación, listado, restauración aislada). |
| `tests/Feature/SessionSecurityTest.php` | 10 | Hash bcrypt, expiración a los 15 min y peticiones en segundo plano. |
| `tests/Feature/WorkflowConcurrencyTest.php` | 9 | Carreras reales con `pcntl_fork`: aprobaciones superpuestas, entregas concurrentes, cancelación frente a entrega y mantención frente a aprobación. |
| `tests/Feature/UsabilityTestSeederTest.php` | 5 | Protecciones y datos del seeder de usabilidad. |
| `tests/Feature/RentalPeriodTest.php` | 4 | Reglas de horario, feriados e intervalos. |
| `tests/Feature/Auth/*` (otros) | 16 | Login, verificación de correo, confirmación de contraseña, cambio de contraseña y registro bloqueado. |
| `tests/Feature/Filament/DatabaseNotificationsTest.php` | 2 | Campana de notificaciones sin polling. |
| `tests/Feature/ExampleTest.php`, `tests/Unit/ExampleTest.php` | 1 + 1 | Plantillas. |

`tests/Feature/DatabaseSeederTest.php` es local y no está versionado.

## 14.2 Pruebas JavaScript

| Archivo | Runner | Qué prueba |
| --- | --- | --- |
| `tests/js/formatRut.test.js` | `node --test` | Formateo del RUT y posición del cursor. |
| `tests/js/session-idle.test.cjs` | `node --test` | Script de inactividad del panel (sin latido, cierre a los 15 min, 401/419). |
| `tests/js/filter-card.test.js` | Vitest + jsdom | Opciones de horario y fechas de `PeriodSearch`/`FilterCard`. |
| `tests/js/car-card.test.js` | Vitest + jsdom | Enlace firmado intacto y maletas opcionales en `CarCard`. |

`npm test` ejecuta ambos runners. La cobertura de Vitest (`vitest.config.js`) solo incluye `resources/js/Components/FilterCard.jsx` y escribe en `coverage/reports` (text + lcov para SonarQube).

## 14.3 Build de assets

| Paso | Comando | Resultado |
| --- | --- | --- |
| Frontend público | `npm run build` (`vite build`) | `public/build/` + `manifest.json` (su hash es la versión de Inertia). |
| Assets de Filament | `php artisan filament:upgrade` (script `post-autoload-dump`) o `php artisan filament:assets` | `public/css/filament`, `public/js/filament` (no versionados). |
| SSR | — | No se usa. |
| Optimización | `php artisan optimize`, `config:cache`, `route:cache`, `view:cache`, `filament:optimize`, `icons:cache` | **No hay script que los ejecute.** `php artisan about` muestra todo sin caché salvo las vistas. `DEPLOYMENT.md` (local) recomienda `config:cache`. ⚠️ Por confirmar el resto en el pipeline real. |

## 14.4 CI/CD y despliegue

**CI** (`.github/workflows/laravel-ci.yml`), en `push` y `pull_request` a `dev`:

1. Checkout sin credenciales persistentes.
2. PHP 8.5 (`shivammathur/setup-php`) con `gd`, `intl` y `pdo_pgsql`; `composer install --no-scripts --no-plugins`.
3. Node 22; `npm ci --ignore-scripts`.
4. Construye la imagen PHP de pruebas, descarga `postgres:17`, exporta ambas a `.tar` y publica sus SHA-256 en `GITHUB_ENV`.
5. `RENTACAR_RUN_JS_TESTS=true bash ./run-isolated-php-tests.sh tests`: PHP, JS y build en aislamiento.

No hay jobs de despliegue, de publicación de paquetes ni de releases.

**Despliegue:** no hay Dockerfile de aplicación, Forge, Vapor, Laravel Cloud ni otra infraestructura en el repositorio. El `DEPLOYMENT.md` local (no versionado) indica que **no hay entorno de producción conectado** y define requisitos generales:

- Servir solo `public/`; `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` estable.
- `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build` (con `VITE_APP_NAME` definido), `php artisan filament:assets` si se usa `--no-scripts`.
- `php artisan migrate --force` y `php artisan config:cache`.
- `php artisan storage:link`, un worker de cola supervisado, un cron para `schedule:run` cada minuto, `SESSION_SECURE_COOKIE=true` con HTTPS y un proxy confiable según el proveedor.
- No usar `composer setup` ni `db:seed` en producción.

⚠️ Por confirmar: proveedor de hosting, dominio, transporte de correo, supervisión del worker y del scheduler, y la ubicación y retención de los respaldos.

**Análisis estático:** SonarQube local (`sonar-project.properties`: fuentes `app`, `bootstrap/app.php`, `bootstrap/providers.php`, `config`, `database`, `resources`, `routes`; PHP 8.5; cobertura PHP y lcov). Script `sonarqube-local.sh`.
