# 3. Estructura de carpetas y archivos

[← Volver al índice](ARCHITECTURE.md)

Árbol de los archivos **versionados** (sin `vendor/`, `node_modules/`, `storage/` ni `public/build/`). Al final se listan los archivos locales que `.gitignore` excluye.

```text
.
├── .github/
│   ├── ci/php-tests.Dockerfile          # Imagen PHP 8.5 + Node 22 para la suite aislada
│   └── workflows/laravel-ci.yml         # CI: pruebas PHP, JS y build en aislamiento
├── app/
│   ├── Filament/
│   │   ├── Auth/                        # Login, RequestPasswordReset, ResetPassword, EditProfile
│   │   ├── Pages/StatisticalReports.php
│   │   ├── Resources/
│   │   │   ├── ActivityLogs/            # ActivityLogResource + Pages/ManageActivityLogs
│   │   │   ├── Customers/               # CustomerResource + Pages/{List,View,Edit}Customer + RelationManagers/ObservationsRelationManager
│   │   │   ├── Employees/               # EmployeeResource + Pages/{List,Create,Edit}Employee
│   │   │   ├── Maintenances/            # MaintenanceResource + Pages/{ListMaintenances,MaintenanceHistory}
│   │   │   ├── Rentals/                 # RentalResource + Pages/{ListRentals,RentalHistory}
│   │   │   ├── ReservationRequests/     # ReservationRequestResource + Pages/{List,View}…, ReservationRequestHistory
│   │   │   └── Vehicles/                # VehicleResource, VehicleMaintenanceActions, Pages/, RelationManagers/, Schemas/VehicleForm
│   │   └── Widgets/Reports/             # CategoryRentalsChart, VehicleRentalsChart
│   ├── Http/
│   │   ├── Controllers/                 # VehicleCatalogController, ReservationRequestController, ProfileController, Auth/*
│   │   ├── Middleware/                  # EnsureAdministrator, ExpireInactiveSession, HandleInertiaRequests
│   │   └── Requests/ProfileUpdateRequest.php
│   ├── Mail/                            # 4 Mailables en cola + Concerns/EscapesMarkdown
│   ├── Models/                          # 11 modelos + Concerns/ResolvesPositiveIntegerRouteKeys
│   ├── Observers/ActivityObserver.php
│   ├── Policies/                        # CustomerPolicy, CustomerObservationPolicy, UserPolicy
│   ├── Providers/
│   │   ├── AppServiceProvider.php
│   │   └── Filament/AdminPanelProvider.php
│   └── Services/                        # Lógica de negocio (8 clases)
├── bootstrap/
│   ├── app.php                          # Rutas, middleware y excepciones
│   └── providers.php                    # AppServiceProvider + AdminPanelProvider
├── config/                              # app, auth, cache, database, filesystems, logging, mail, queue, services, session
├── database/
│   ├── factories/UserFactory.php
│   ├── migrations/                      # 29 migraciones
│   └── seeders/                         # DatabaseSeeder (vacío), UsabilityTestSeeder
├── lang/
│   ├── es.json                          # Textos de paginación y páginas de error
│   └── es/{pagination,validation}.php
├── public/
│   ├── .htaccess, index.php, favicon.ico, robots.txt
├── resources/
│   ├── css/app.css                      # Tailwind 4
│   ├── js/
│   │   ├── app.jsx                      # createInertiaApp
│   │   ├── Components/                  # 9 componentes + formatRut.js
│   │   └── Pages/                       # Home, Vehicles, RequestRental, Help, Auth/{ConfirmPassword,VerifyEmail}
│   └── views/
│       ├── app.blade.php                # Vista raíz de Inertia
│       ├── emails/                      # 4 plantillas Markdown de correo
│       └── filament/                    # session-idle, pages/statistical-reports, resources/vehicles/pages/list-vehicles
├── routes/
│   ├── auth.php, console.php, web.php
├── tests/
│   ├── Feature/                         # Pruebas PHP (Auth/, Filament/ y archivos sueltos)
│   ├── Unit/ExampleTest.php
│   ├── js/                              # Node test runner + Vitest
│   └── TestCase.php
├── artisan, composer.json, composer.lock, package.json, package-lock.json
├── vite.config.js, vitest.config.js, postcss.config.js, tailwind.config.js, jsconfig.json
├── phpunit.xml, run-isolated-php-tests.sh
├── sonar-project.properties, sonarqube-local.sh
├── .editorconfig, .gitattributes, .gitignore, .npmrc, .env.example
├── AGENTS.md, CLAUDE.md                 # Guías para agentes de IA (Laravel Boost)
├── README.md, PLAN_CIERRE_AUDITORIA_SEGURIDAD.md
└── rentacar_schema.sql                  # Vacío (0 bytes)
```

## `app/Http/Controllers`

| Archivo | Rol |
| --- | --- |
| `Controller.php` | Clase base abstracta vacía. |
| `VehicleCatalogController.php` | `home()` muestra el buscador (`Home`); `index()` valida filtros, busca vehículos disponibles, pagina de a 9 y firma un enlace de solicitud por vehículo (`Vehicles`); `requestRental()` valida el enlace firmado y muestra el formulario (`RequestRental`). Métodos privados `businessCalendar()` y `serializeVehicle()`. |
| `ReservationRequestController.php` | `store()` registra la solicitud. Métodos estáticos compartidos con el catálogo: `selectedPeriod()` (firma y vigencia del enlace), `isAvailable()`, `backToCatalog()`, `catalogUrl()` y `abortIfPeriodExpired()`. Constante `RESULTS_FILTERS`. |
| `ProfileController.php` | `update()`: actualiza nombre y correo (`PATCH /profile`). Heredado de Breeze; no hay página React que lo use. |
| `Auth/AuthenticatedSessionController.php` | `destroy()`: `POST /logout`. |
| `Auth/ConfirmablePasswordController.php` | `show()` renderiza `Auth/ConfirmPassword`; `store()` confirma la contraseña. |
| `Auth/EmailVerificationPromptController.php` | Renderiza `Auth/VerifyEmail` o redirige al dashboard. |
| `Auth/EmailVerificationNotificationController.php` | Reenvía el correo de verificación. |
| `Auth/VerifyEmailController.php` | Marca el correo como verificado. |
| `Auth/PasswordController.php` | `PUT /password`: cambio de contraseña. |

## `app/Http/Middleware`

| Archivo | Rol |
| --- | --- |
| `HandleInertiaRequests.php` | Vista raíz `app`, versión de assets y props compartidas (`errors`, `flash.success`, `flash.notice`). Ver [§4](request-lifecycle.md#handleinertiarequests). |
| `ExpireInactiveSession.php` | Cierra la sesión tras `session.lifetime` minutos sin actividad real (15 por defecto) o si la sesión se autenticó con "recordarme". Las peticiones de Livewire en segundo plano no renuevan el plazo. |
| `EnsureAdministrator.php` | `abort_unless($request->user()?->isAdministrator(), 403)`. Solo protege `GET /register`. |

## `app/Http/Requests` y `app/Http/Resources`

- `Requests/ProfileUpdateRequest.php`: reglas `name` (máx. 150), `email` (minúsculas, único) y `current_password` si cambia el correo.
- `app/Http/Resources`: **no existe**.

## `app/Models`

| Archivo | Tabla | Notas |
| --- | --- | --- |
| `User.php` | `users` | Implementa `FilamentUser`. `isAdministrator()` y `canAccessPanel()`. Atributos `#[Fillable]` y `#[Hidden]`. |
| `Vehicle.php` | `vehicles` | Disponibilidad, búsqueda normalizada, estado operativo y mutator de patente. |
| `VehicleVersion.php` | `vehicle_versions` | `firstOrCreateForSpecifications()`. |
| `VehicleModel.php` | `vehicle_models` | Pertenece a marca y categoría. |
| `Brand.php` | `brands` | `findOrCreateByName()` sin distinguir mayúsculas. |
| `VehicleCategory.php` | `vehicle_categories` | — |
| `ReservationRequest.php` | `reservation_requests` | `estimatedAmount()`. |
| `Rental.php` | `rentals` | `canStartToday()`, `isOverdue()`, `displayStatus()`, scopes `overlappingPeriod` y `overdue`. |
| `Customer.php` | `customers` | `SoftDeletes`, RUT normalizado y validado (módulo 11). |
| `CustomerObservation.php` | `customer_observations` | — |
| `Maintenance.php` | `maintenances` | Scope `blocking` y `displayStatus()`. |
| `ActivityLog.php` | `activity_logs` | `changed_fields` como array. |
| `Concerns/ResolvesPositiveIntegerRouteKeys.php` | — | Convierte IDs mal formados en 404 en lugar de un error de cast de PostgreSQL. |

Detalle completo en [§9](database.md).

## `app/Policies`, `app/Observers` y eventos

- `Policies/CustomerPolicy.php`, `Policies/CustomerObservationPolicy.php` y `Policies/UserPolicy.php`: ver [§10](auth.md).
- `Observers/ActivityObserver.php`: `created`, `updated` (solo si cambian campos distintos de timestamps, `remember_token` y `deleted_at`), `deleted` y `restored`.
- `app/Events`, `app/Listeners`, `app/Jobs` y `app/Notifications`: **no existen**. Los listeners son closures en `AppServiceProvider` y las notificaciones se construyen con `Filament\Notifications\Notification`.

## `app/Mail`

| Archivo | Asunto | Plantilla | Disparado por |
| --- | --- | --- | --- |
| `ReservationRequestStatusMail.php` | "Solicitud de arriendo recibida / aprobada / rechazada" | `resources/views/emails/reservation-request-status.blade.php` | `ReservationRequestController::store()`, `RentalWorkflow::approve()` y `RentalWorkflow::reject()` |
| `RentalStartedMail.php` | "Entrega del vehículo registrada" | `emails/rental-started.blade.php` | `RentalWorkflow::start()` |
| `RentalCustomerCancellationMail.php` | "Reserva cancelada a solicitud del cliente" | `emails/rental-customer-cancellation.blade.php` | `RentalWorkflow::cancelBeforePickup()` |
| `RentalCancelledMail.php` | "Reserva cancelada por falta de retiro" | `emails/rental-cancelled.blade.php` | `RentalWorkflow::closeReservation()` |
| `Concerns/EscapesMarkdown.php` | — | — | Escapa los textos del usuario como entidades numéricas para que no se interpreten como Markdown. |

## `app/Services`

| Archivo | Métodos públicos | Usado por |
| --- | --- | --- |
| `RentalWorkflow.php` | `approve`, `reject`, `start`, `complete`, `cancelBeforePickup`, `closeReservation` | `ReservationRequestResource`, `RentalResource` |
| `VehicleMaintenance.php` | `activateDue`, `notifyAlerts`, `start`, `schedule`, `cancel`, `complete` | `routes/console.php`, `VehicleMaintenanceActions`, `MaintenanceResource`, `ListMaintenances` |
| `RentalPeriod.php` | `nextPickupDate`, `validate` (estáticos) | `VehicleCatalogController`, `ReservationRequestController`, `RentalWorkflow` |
| `MonthlyRentalReport.php` | `forMonth` | `StatisticalReports` |
| `EmployeeManagement.php` | `unlink` | `EmployeeResource::unlinkAction()` |
| `DatabaseBackup.php` | `versions`, `latestCreatedAt`, `isDue`, `isOverdue`, `create`, `restore` | Comandos `db:backup*` |
| `ActivityRecorder.php` | `record` | `ActivityObserver`, listeners de `AppServiceProvider` |
| `SessionRevoker.php` | `revoke` | Listener de `PasswordReset`, `EmployeeManagement` |

## `app/Filament/`

| Ruta | Contenido |
| --- | --- |
| `Auth/Login.php` | Oculta "Recordarme" y muestra el mensaje `session('status')` (por ejemplo, sesión expirada). |
| `Auth/RequestPasswordReset.php` | Respuesta uniforme, límite por IP y correo, y enlace solo para cuentas que pueden entrar al panel. |
| `Auth/ResetPassword.php` | Exige `user_id` en la URL y lo agrega a las credenciales del broker. |
| `Auth/EditProfile.php` | Nombre máx. 150, correo en minúsculas; anula `email_verified_at` si cambia el correo. |
| `Pages/StatisticalReports.php` | Reporte mensual (`/admin/reportes-estadisticos`). |
| `Resources/*` | Siete recursos (ver [§5c](routes.md#c-panel-filament) y [§8](filament.md)). |
| `Resources/Vehicles/Schemas/VehicleForm.php` | Esquema del formulario de vehículos. |
| `Resources/Vehicles/VehicleMaintenanceActions.php` | Acciones "Poner en mantención" y "Finalizar mantención". |
| `Resources/Vehicles/Tables/` | **Carpeta vacía** (no versionada). |
| `Widgets/Reports/*` | Gráficos de Chart.js de Filament, insertados manualmente en el reporte. |

No hay Clusters. `app/Providers/Filament/AdminPanelProvider.php` define el único panel (ver [§8](filament.md)).

## `resources/js/`

| Ruta | Contenido |
| --- | --- |
| `app.jsx` | Punto de entrada `createInertiaApp`. |
| `Pages/Home.jsx` | Buscador por período. |
| `Pages/Vehicles.jsx` | Resultados, filtros y "Cambiar fechas". Exporta `formatDay()`. |
| `Pages/RequestRental.jsx` | Formulario de solicitud (`useForm`). |
| `Pages/Help.jsx` | Horarios y proceso. |
| `Pages/Auth/ConfirmPassword.jsx`, `Pages/Auth/VerifyEmail.jsx` | Heredadas de Breeze. |
| `Components/*` | Ver [§7](frontend.md#componentes). |

No hay `Layouts/`, `hooks/`, `types/` ni `ssr.jsx`.

## `routes/`

| Archivo | Contenido |
| --- | --- |
| `web.php` | Catálogo, ayuda, solicitud, endpoints de sesión y perfil. Incluye `auth.php`. |
| `auth.php` | Alias que redirigen a Filament y rutas Breeze residuales. |
| `console.php` | Comandos `maintenances:*` y `db:backup*`, y el calendario del scheduler. |
| `api.php`, `channels.php` | **No existen.** |

## `database/`

- `migrations/`: 3 de base de Laravel (`users`, `cache`, `jobs`) y 26 propias. Ver [§9](database.md#94-migraciones-relevantes).
- `seeders/DatabaseSeeder.php` (vacío) y `seeders/UsabilityTestSeeder.php`.
- `factories/UserFactory.php`: única factory.

## `config/` (solo lo que difiere del esqueleto de Laravel)

Según `git log -p -- config`:

| Archivo | Cambio |
| --- | --- |
| `config/app.php` | `locale` por defecto `es`; clave propia `business_timezone => 'America/Santiago'` (la aplicación guarda en `UTC`). |
| `config/database.php` | Conexión por defecto `pgsql`; bloque `backups` (`BACKUP_PATH`, `BACKUP_PG_BIN`); conexión `backup_restore` (`RESTORE_DB_*`). |
| `config/session.php` | `lifetime` por defecto 15 minutos. |

Los demás archivos (`auth`, `cache`, `filesystems`, `logging`, `mail`, `queue`, `services`) mantienen los valores del esqueleto. Un `config/reservation_requests.php` existió y se eliminó en el commit `0b0d88c` ("remove automatic expiration").

## Raíz del repositorio

| Archivo | Propósito |
| --- | --- |
| `run-isolated-php-tests.sh` | Ejecuta PHPUnit dentro de contenedores efímeros PHP y PostgreSQL (Colima en macOS o un runner de GitHub Actions). |
| `sonar-project.properties`, `sonarqube-local.sh` | Análisis estático local con SonarQube. |
| `boost.json`, `.mcp.json`, `AGENTS.md`, `CLAUDE.md` | Configuración de Laravel Boost para agentes de IA. |
| `PLAN_CIERRE_AUDITORIA_SEGURIDAD.md` | Plan de cierre de una auditoría de seguridad. |
| `rentacar_schema.sql` | Archivo vacío. |

**Archivos locales excluidos por `.gitignore`:** `DEPLOYMENT.md`, `PENDIENTES_Y_ESTADO_CONSOLIDADO.md`, `REGLAS_NEGOCIO_Y_DECISIONES.md`, `REMEDIACION_E_ISSUES.md`, `REVISION_LARAVEL_Y_INSTALACION_MAC.md`, `database/seeders/DevelopmentSeeder.php`, `tests/Feature/DatabaseSeederTest.php`, `auditoria-seguridad/`, `coverage/`, `public/css/filament`, `public/js/filament` y otros. No llegan a otros clones.
