# Arquitectura de Rentacar

Documento principal de arquitectura. Explica qué hace la aplicación, con qué tecnologías está construida y cómo se reparten las responsabilidades. El detalle de cada área está en los demás archivos de `docs/`.

> **Base del análisis.** Rama `pendientes`, commit `af3c41e` (2026-11-22). Las versiones, rutas, eventos, tareas y tablas se obtuvieron con `php artisan about`, `route:list`, `event:list`, `schedule:list`, `model:show`, `db:show`, `dev:list`, `composer show --direct` y `npm ls --depth=0` sobre la copia local. Lo que no se pudo determinar desde el código aparece marcado como **⚠️ Por confirmar**.

## Índice

1. [Resumen general](#1-resumen-general)
   1. [Qué hace la aplicación](#11-qué-hace-la-aplicación)
   2. [Tipos de usuario](#12-tipos-de-usuario)
   3. [Versiones exactas](#13-versiones-exactas)
   4. [Paquetes clave](#14-paquetes-clave)
   5. [Cómo levantar el proyecto en local](#15-cómo-levantar-el-proyecto-en-local)
2. [Arquitectura](#2-arquitectura)
   1. [Diagrama general](#21-diagrama-general)
   2. [Separación entre Inertia/React y Filament/Livewire](#22-separación-entre-inertiareact-y-filamentlivewire)
   3. [Dónde vive la lógica de negocio](#23-dónde-vive-la-lógica-de-negocio)
   4. [Patrones usados](#24-patrones-usados)
3. [Estructura de carpetas y archivos](structure.md)
4. [Ciclo de arranque y ciclo de vida de una petición](request-lifecycle.md)
5. [Rutas](routes.md)
   - [a) Rutas web/Inertia](routes.md#a-rutas-webinertia)
   - [b) Rutas API](routes.md#b-rutas-api)
   - [c) Panel Filament](routes.md#c-panel-filament)
6. [Flujos de peticiones](flows.md)
7. [Frontend (React + Inertia)](frontend.md)
8. [Panel de administración (Filament)](filament.md)
9. [Base de datos (PostgreSQL)](database.md)
10. [Autenticación y autorización](auth.md)
11. [Procesos en segundo plano](background.md)
12. [Integraciones externas](configuration.md#12-integraciones-externas)
13. [Configuración y variables de entorno](configuration.md#13-configuración-y-variables-de-entorno)
14. [Testing, build y despliegue](testing-deployment.md)
15. [Observaciones técnicas](technical-notes.md)

---

## 1. Resumen general

### 1.1 Qué hace la aplicación

Rentacar gestiona el arriendo de vehículos de una sucursal en **Limache, Chile**, que es el único lugar de retiro (`Rule::in(['Limache'])` en `app/Http/Controllers/VehicleCatalogController.php`). La aplicación tiene dos partes:

- **Un sitio público** (Inertia + React) donde cualquier persona, sin cuenta, busca vehículos disponibles en un período y envía una **solicitud de arriendo** con sus datos de contacto.
- **Un panel interno** (Filament, en `/admin`) donde el personal revisa las solicitudes, las aprueba o rechaza, registra la entrega y la devolución de los vehículos, gestiona la flota, las mantenciones, los clientes y los empleados, y consulta reportes y el registro de actividad.

Ciclo de negocio principal:

```mermaid
flowchart LR
    A[Catálogo público<br/>/vehiculos] --> B[Solicitud<br/>reservation_requests.status = pending]
    B -->|Aceptar| C[Arriendo reservado<br/>rentals.status = reserved]
    B -->|Rechazar| R[Solicitud rechazada]
    C -->|Registrar entrega| D[Arriendo activo<br/>active]
    D -->|Finalizar arriendo| E[Finalizado<br/>completed]
    C -->|Cancelación solicitada<br/>o reserva sin retiro| X[Cancelado<br/>cancelled]
```

Una solicitud **no confirma** una reserva: la disponibilidad se vuelve a comprobar al aprobarla (`RentalWorkflow::approve`) y al entregar el vehículo (`RentalWorkflow::start`), ambos en `app/Services/RentalWorkflow.php`.

Glosario del dominio:

| Término | Modelo / tabla | Descripción |
| --- | --- | --- |
| Solicitud de arriendo | `ReservationRequest` / `reservation_requests` | Pedido del público para un vehículo y un período. Estados: `pending`, `approved`, `rejected`. |
| Arriendo | `Rental` / `rentals` | Se crea al aceptar una solicitud. Estados: `reserved`, `active`, `completed`, `cancelled`; "Atrasado" se calcula (`Rental::isOverdue()`). |
| Cliente | `Customer` / `customers` | Se crea o reutiliza por RUT al aceptar una solicitud. Admite borrado lógico. |
| Observación | `CustomerObservation` / `customer_observations` | Nota del personal sobre un cliente; no se edita ni se borra. |
| Vehículo | `Vehicle` → `VehicleVersion` → `VehicleModel` → `Brand` / `VehicleCategory` | Catálogo normalizado en cuatro niveles. |
| Mantención | `Maintenance` / `maintenances` | Programada (`scheduled`), en curso (`in_progress`), realizada (`completed`) o cancelada (`cancelled`). Bloquea la disponibilidad. |
| Personal | `User` / `users` | Roles `admin` y `employee`; `is_active = false` significa desvinculado. |
| Registro de actividad | `ActivityLog` / `activity_logs` | Auditoría de altas, cambios, bajas, restauraciones y accesos. |

### 1.2 Tipos de usuario

| Usuario | Cómo se identifica | Interfaz | Para qué la usa |
| --- | --- | --- | --- |
| Visitante / cliente potencial | Sin autenticación | Inertia/React: `/`, `/vehiculos`, `/ayuda`, `/solicitud/{vehicle}` | Buscar disponibilidad por fecha y hora, filtrar y enviar una solicitud. No tiene cuenta: sus datos viajan en la solicitud y recibe correos. |
| Empleado | `users.role = 'employee'` y `is_active = true` | Filament `/admin` | Solicitudes, arriendos, vehículos, mantenciones, clientes, observaciones y reportes. |
| Administrador | `users.role = 'admin'` y `is_active = true` (`User::isAdministrator()`) | Filament `/admin` | Lo mismo que el empleado, más **Gestionar empleados** y **Registro de actividad**. |
| Personal desvinculado | `is_active = false` | Ninguna | `User::canAccessPanel()` lo rechaza y `EmployeeManagement::unlink()` revoca sus sesiones. |

La parte Inertia es **exclusivamente pública**: el personal no tiene páginas React propias, salvo dos páginas heredadas de Breeze (`resources/js/Pages/Auth/ConfirmPassword.jsx` y `resources/js/Pages/Auth/VerifyEmail.jsx`) a las que ningún flujo envía (ver [§15](technical-notes.md)). Todas las rutas de autenticación del sitio (`/login`, `/forgot-password`, `/profile`, `/register`) redirigen al panel Filament.

### 1.3 Versiones exactas

| Componente | Versión instalada | Restricción declarada | Fuente |
| --- | --- | --- | --- |
| PHP | 8.5.12 (local y CI 8.5) | `^8.3` | `php artisan about`, `composer.json`, `.github/workflows/laravel-ci.yml` |
| Laravel | 13.42.0 | `^13.17` | `php artisan about` |
| Inertia (adaptador servidor) | `inertiajs/inertia-laravel` 2.0.27 | `^2.0` | `composer show` |
| Inertia (cliente) | `@inertiajs/react` 2.3.28 | `^2.0.0` | `npm ls` |
| React / React DOM | 18.3.1 | `^18.2.0` | `npm ls` |
| Filament | 5.9.0 | `^5.0` | `php artisan about` |
| Livewire | 4.4.8 (dependencia de Filament) | — | `php artisan about` |
| PostgreSQL | 18.6 en local; 17 en CI | — | `php artisan db:show`, workflow de CI |
| Node.js | 24.21.0 en local; 22 en CI | README: rama 22, ≥ 22.22.2 | `node -v`, `README.md` |
| Vite | 8.3.8 | `^8.0.0` | `npm ls` |
| Tailwind CSS | 4.3.3 | `^4.0.0` | `npm ls` |
| Ziggy | `tightenco/ziggy` 2.6.4 | `^2.0` | `composer show` |
| PHPUnit | 12.5.35 | `^12.5.12` | `composer show` |
| Vitest | 5.1.0 | `^5.1.0` | `npm ls` |
| TypeScript | **No se usa.** El frontend es JSX (`.jsx`) con `jsconfig.json` | — | `resources/js/` |

### 1.4 Paquetes clave

**Composer (`composer.json`)**

| Paquete | Versión | Para qué sirve en este proyecto |
| --- | --- | --- |
| `laravel/framework` | 13.42.0 | Núcleo: rutas, Eloquent, colas, correo, scheduler. |
| `filament/filament` | 5.9.0 | Panel `/admin` completo: recursos, formularios, tablas, acciones, notificaciones en base de datos, login y recuperación de contraseña. Arrastra Livewire 4. |
| `inertiajs/inertia-laravel` | 2.0.27 | `Inertia::render()` y el middleware `App\Http\Middleware\HandleInertiaRequests`. |
| `tightenco/ziggy` | 2.6.4 | Directiva `@routes` en `resources/views/app.blade.php`; expone `window.route()` a React. |
| `laravel/sanctum` | 4.3.3 | Instalado, pero **sin uso efectivo**: solo registra `GET /sanctum/csrf-cookie`. No hay API, ni `HasApiTokens` en `User`, ni tabla `personal_access_tokens`. |
| `laravel/tinker` | 3.0.2 | REPL. El README lo usa para promover la primera cuenta a administrador. |
| `laravel/breeze` (dev) | 2.4.2 | Origen del scaffolding de autenticación (`app/Http/Controllers/Auth/*`, `routes/auth.php`). No se usa en tiempo de ejecución. |
| `laravel/boost` (dev) | 2.10.1 | Servidor MCP para agentes de IA (`.mcp.json`, `boost.json`); registra `POST /_boost/browser-logs`. |
| `laravel/pail` (dev) | 1.2.7 | `php artisan pail`, logs en terminal (proceso `logs` de `php artisan dev`). |
| `laravel/pao` (dev) | 1.1.5 | Salida de PHPUnit adaptada a agentes. |
| `laravel/pint` (dev) | 1.32.1 | Formateo de PHP. |
| `phpunit/phpunit`, `mockery/mockery`, `nunomaduro/collision`, `fakerphp/faker` (dev) | — | Pruebas. |

No hay Spatie (Permission ni otros), Horizon, Wayfinder, Telescope ni Pulse. `phpunit.xml` define `PULSE_ENABLED`, `TELESCOPE_ENABLED` y `NIGHTWATCH_ENABLED`, pero esos paquetes no están instalados.

**npm (`package.json`)**

| Paquete | Versión | Uso real en el código |
| --- | --- | --- |
| `@inertiajs/react` | 2.3.28 | `createInertiaApp`, `Link`, `Head`, `useForm`, `usePage`, `router`. |
| `react`, `react-dom` | 18.3.1 | UI pública. |
| `vite`, `laravel-vite-plugin`, `@vitejs/plugin-react` | 8.3.8 / 3.2.0 / 6.1.1 | Build y HMR (`vite.config.js`); `resolvePageComponent` en `resources/js/app.jsx`. |
| `tailwindcss`, `@tailwindcss/postcss`, `postcss` | 4.3.3 | Estilos; se cargan desde `postcss.config.js` y `resources/css/app.css`. |
| `lucide-react` | 1.48.0 | Iconos en `CarCard.jsx` y `VehicleSummary.jsx`. |
| `vitest`, `jsdom`, `@vitest/coverage-v8` | 5.1.0 / 30.1.3 | Pruebas de componentes (`vitest.config.js`). |
| `@laravel/multiplex` (opcional) | 0.4.4 | Lo usa `php artisan dev` para correr los procesos de desarrollo. |
| `recharts`, `@headlessui/react`, `@tailwindcss/vite`, `@tailwindcss/forms`, `autoprefixer`, `concurrently` | — | **Instalados pero no usados** por el código ni la configuración activa (ver [§15](technical-notes.md)). |

### 1.5 Cómo levantar el proyecto en local

No hay Sail ni Docker para desarrollo. Docker solo se usa para la suite PHP aislada (ver [§14](testing-deployment.md)). Pasos (según `README.md`):

```bash
git clone https://github.com/Lynx1548-dev/Proyecto-de-titulo.git
cd Proyecto-de-titulo
cp .env.example .env            # Ajustar DB_* a una base PostgreSQL vacía (no hay soporte para SQLite)
composer install --no-interaction
npm ci --ignore-scripts
php artisan key:generate --no-interaction
php artisan migrate --no-interaction
php artisan storage:link --no-interaction   # fotos de vehículos en storage/app/public
npm run build
```

- `composer setup` (script de `composer.json`) hace casi lo mismo, incluido `migrate --force`. No debe ejecutarse en producción porque genera una clave nueva.
- **Primera cuenta del personal:** `php artisan make:filament-user --panel=admin`. El modelo crea la cuenta con rol `employee` (`User::$attributes`). En una instalación nueva con una sola cuenta, el README la promueve con `php artisan tinker --execute 'App\Models\User::sole()->update(["role" => "admin"]);'`.
- **Seeders:** `DatabaseSeeder` está vacío a propósito. `UsabilityTestSeeder` solo corre en la base `rentacar_usabilidad` (entorno `local`) o en una base de pruebas aislada.
- **Desarrollo diario:** `composer dev` ejecuta `php artisan dev`, que según `php artisan dev:list` levanta cuatro procesos: `php artisan serve`, `php artisan queue:listen --tries=1 --timeout=0`, `php artisan pail --timeout=0` y `npm run dev`.
- **El scheduler no forma parte de `composer dev`.** Para activar mantenciones, avisos y respaldos hay que ejecutar `php artisan schedule:work` en otra terminal; los respaldos necesitan `pg_dump`/`pg_restore`.
- Sitio público en `/` y panel en `/admin/login`.

---

## 2. Arquitectura

### 2.1 Diagrama general

```mermaid
flowchart TB
    subgraph Navegador
        R18["React 18 + Inertia<br/>resources/js/app.jsx"]
        LWJS["Filament / Livewire JS<br/>+ resources/views/filament/session-idle.blade.php"]
    end

    subgraph Laravel["Laravel 13 · PHP 8.5"]
        Router["Router<br/>routes/web.php · routes/auth.php"]
        WebMW["Grupo web + ExpireInactiveSession<br/>+ HandleInertiaRequests"]
        Ctrl["Controladores<br/>VehicleCatalogController<br/>ReservationRequestController"]
        Inertia["Inertia::render<br/>vista raíz resources/views/app.blade.php"]
        Panel["Panel Filament 'admin' /admin<br/>app/Providers/Filament/AdminPanelProvider.php"]
        LW["Livewire 4<br/>POST /livewire-*/update"]
        Res["Recursos, páginas y widgets<br/>app/Filament/*"]
        Svc["Servicios<br/>app/Services/*"]
        Models["Modelos Eloquent<br/>app/Models/* + ActivityObserver"]
        Sched["Scheduler y comandos<br/>routes/console.php"]
        Queue["Cola 'database'<br/>Mailables ShouldQueue"]
    end

    subgraph Infra["Infraestructura"]
        PG[("PostgreSQL<br/>datos, sesiones, caché, jobs,<br/>notificaciones")]
        Disk[["Disco public<br/>storage/app/public/vehicles"]]
        Backup[["Respaldos privados<br/>storage/app/private/database-backups<br/>o BACKUP_PATH"]]
        RestoreDB[("Base aislada de restauración<br/>conexión backup_restore")]
        Mail[/"Transporte de correo<br/>MAIL_MAILER (log por defecto)"/]
    end

    R18 -- "GET/POST con X-Inertia" --> Router
    Router --> WebMW --> Ctrl --> Inertia
    Inertia -- "HTML con data-page o JSON" --> R18
    LWJS -- "/admin/* y Livewire updates" --> Panel
    Panel --> LW --> Res
    Ctrl --> Svc
    Res --> Svc
    Svc --> Models
    Ctrl --> Models
    Models --> PG
    Res -- "FileUpload" --> Disk
    Svc -- "Mail::queue" --> Queue --> PG
    Queue -- "queue:work" --> Mail
    Sched --> Svc
    Sched -- "pg_dump" --> Backup
    Sched -- "pg_restore (db:backup:restore)" --> RestoreDB
```

No hay caché Redis, almacenamiento S3, broadcasting ni servicios de pago. Sesiones, caché y cola usan PostgreSQL (`SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database` en `.env.example`).

### 2.2 Separación entre Inertia/React y Filament/Livewire

| Aspecto | Sitio público (Inertia + React) | Panel interno (Filament + Livewire) |
| --- | --- | --- |
| Usuarios | Visitantes anónimos | Personal autenticado (`admin`, `employee`) |
| Rutas | `routes/web.php` (catálogo, ayuda, solicitud) | Generadas por `AdminPanelProvider` bajo `/admin` |
| Render | Controlador → `Inertia::render('Página', props)` → componente en `resources/js/Pages` | Componentes Livewire de Filament, renderizados en el servidor con Blade |
| Middleware | Grupo `web` + `ExpireInactiveSession` + `HandleInertiaRequests` + `AddLinkHeadersForPreloadedAssets` | Lista propia del panel + `Filament\Http\Middleware\Authenticate` + `ExpireInactiveSession` |
| Validación | `$request->validate()` en línea en los controladores y `RentalPeriod::validate()` | Reglas de los componentes de formulario de Filament y `ValidationException` lanzadas por los servicios |
| Estilos | Tailwind 4 compilado por Vite (`resources/css/app.css`) | Tema de Filament (assets publicados en `public/css/filament` y `public/js/filament`) |
| Escritura en BD | Solo `reservation_requests` (y las notificaciones para el personal) | Todas las tablas de negocio |

**Qué comparten:**

- Los mismos modelos de `app/Models` y la misma base PostgreSQL.
- El guard `web` y la tabla `sessions`. El middleware `ExpireInactiveSession` corre en ambas interfaces.
- Las reglas de período (`app/Services/RentalPeriod.php`) y de disponibilidad (`Vehicle::scopeAvailableBetween()`), que usan el catálogo público, el envío de solicitudes y la aprobación en el panel.
- El puente público → panel: `ReservationRequestController::store()` crea una notificación de base de datos de Filament (`Filament\Notifications\Notification`) para todo el personal activo, con un enlace a `ReservationRequestResource::getUrl('view')`.

### 2.3 Dónde vive la lógica de negocio

| Capa | Ubicación | Responsabilidad |
| --- | --- | --- |
| Servicios | `app/Services/` | Reglas transaccionales: `RentalWorkflow` (aprobar, rechazar, entregar, finalizar, cancelar), `VehicleMaintenance` (programar, iniciar, finalizar, cancelar, activar vencidas, avisos), `RentalPeriod` (horarios, feriados, validación de período), `EmployeeManagement` (desvincular), `MonthlyRentalReport` (reporte), `DatabaseBackup` (respaldos), `ActivityRecorder` y `SessionRevoker` (soporte). |
| Modelos | `app/Models/` | Scopes de consulta (`availableBetween`, `overdue`, `overlappingPeriod`, `blocking`, `search`, `withOperationalStatus`), estados calculados (`isOverdue`, `canStartToday`, `displayStatus`, `operationalStatus`) y normalización (`Customer::normalizeRut`, `Customer::hasValidRutCheckDigit`, `Vehicle::normalizeLicensePlate`, `Brand::findOrCreateByName`, `VehicleVersion::firstOrCreateForSpecifications`). |
| Controladores | `app/Http/Controllers/` | Catálogo y solicitud pública. `ReservationRequestController::store()` contiene lógica de negocio propia: validación, deduplicación, bloqueo del vehículo, creación, correo y notificación. |
| Filament | `app/Filament/` | Formularios, tablas y acciones que llaman a los servicios. `CreateVehicle` y `EditVehicle` contienen además la resolución marca → categoría → modelo → versión en `mutateFormDataBeforeCreate/Save`. |
| Observador | `app/Observers/ActivityObserver.php` | Auditoría genérica de 11 modelos. |
| Base de datos | Migraciones | Invariantes críticos como restricciones `CHECK`, índices únicos de expresión y un trigger (ver [§9](database.md)). |

No existen las carpetas `app/Actions`, `app/Repositories`, `app/Jobs`, `app/Events`, `app/Listeners`, `app/Notifications`, `app/Console` ni `app/Http/Resources`.

### 2.4 Patrones usados

| Patrón | ¿Se usa? | Dónde |
| --- | --- | --- |
| Services | Sí | `app/Services/*`, resueltos con `app(Servicio::class)` desde Filament y controladores. |
| Actions (clases de acción) | No | — |
| Repositories | No | — |
| DTOs | No | Se pasan arrays con forma documentada en PHPDoc (`array{start_date: string, ...}`). |
| Form Requests | Mínimo | Solo `app/Http/Requests/ProfileUpdateRequest.php` (ruta heredada `PATCH /profile`). El resto valida en línea o en Filament. |
| API Resources | No | Los controladores serializan a mano (`VehicleCatalogController::serializeVehicle()`). |
| Policies | Sí | `CustomerPolicy`, `CustomerObservationPolicy`, `UserPolicy` (autodescubiertas). Los demás recursos autorizan con `can*()` estáticos en el Resource. |
| Observers | Sí | `ActivityObserver`, registrado en `AppServiceProvider::boot()`. |
| Listeners en closure | Sí | `Login`, `Failed`, `Logout` y `PasswordReset` en `AppServiceProvider::boot()`. |
| Scopes y estados calculados en el modelo | Sí | `Vehicle`, `Rental`, `Maintenance`. |
| Bloqueo pesimista | Sí | `DB::transaction()` + `lockForUpdate()` en todos los servicios de flujo y en `ReservationRequestController::store()`. |
| URLs firmadas temporales | Sí | Enlaces de solicitud (`URL::temporarySignedRoute('rental.request', now()->addHours(2), ...)`). |
| Mailables en cola tras el commit | Sí | `app/Mail/*` implementan `ShouldQueue` y llaman a `afterCommit()`. |
| Traits (Concerns) | Sí | `App\Models\Concerns\ResolvesPositiveIntegerRouteKeys`, `App\Mail\Concerns\EscapesMarkdown`. |
| Acciones Filament reutilizables | Sí | Métodos estáticos: `ReservationRequestResource::workflowActions()`, `ReservationRequestResource::runWorkflow()`, `CustomerResource::deleteAction()`, `EmployeeResource::unlinkAction()`, `VehicleMaintenanceActions::make()`. |
| Esquema de formulario separado | Parcial | Solo `app/Filament/Resources/Vehicles/Schemas/VehicleForm.php`; los demás recursos definen el formulario en el propio Resource. |
