# 5. Rutas

[← Volver al índice](ARCHITECTURE.md)

Fuente: `php artisan route:list --except-vendor -v` y `--only-vendor`. Todas las rutas de `routes/web.php` y `routes/auth.php` pasan por el grupo `web`, que incluye `ExpireInactiveSession`, `HandleInertiaRequests` y `AddLinkHeadersForPreloadedAssets` (ver [§4](request-lifecycle.md)). En la columna de middlewares solo se listan los adicionales.

## a) Rutas web/Inertia

### Sitio público

| Método | URI | Nombre | Controlador@método | Middlewares | Página React | Props que envía | Descripción |
| --- | --- | --- | --- | --- | --- | --- | --- |
| GET\|HEAD | `/` | `home` | `VehicleCatalogController@home` | — | `Home` → `resources/js/Pages/Home.jsx` | `filters` {`pickup_location`, `start_date`, `end_date`, `start_time`, `end_time`}, `today`, `earliestPickup`, `businessTime` | Buscador por período. Si la URL trae `start_date` y `end_date` y no hay errores en sesión (marcador antiguo), redirige a `/vehiculos?...&bookmark=1`. Borra `catalog.period` de la sesión. Si un filtro antiguo falló, muestra un `notice`. |
| GET\|HEAD | `/vehiculos` | `vehicles` | `VehicleCatalogController@index` | — | `Vehicles` → `resources/js/Pages/Vehicles.jsx` | `vehicles` (paginador, 9 por página, con `request_url` firmado por vehículo), `filters` (período + `transmission`, `category`, `min_price`, `max_price`), `today`, `earliestPickup`, `businessTime`, `hasSearched`, `filterOptions` {`transmissions`, `categories`} | Valida los filtros con `$request->validate()` y el período con `RentalPeriod::validate()`. Guarda `catalog.period` en sesión y consulta `Vehicle::availableBetween()`. Sin búsqueda devuelve una lista vacía (`whereRaw('1 = 0')`). Si la página pedida quedó vacía, redirige a la última. |
| GET\|HEAD | `/ayuda` | `help` | `Inertia\Controller` (`Route::inertia('/ayuda', 'Help')`) | — | `Help` → `resources/js/Pages/Help.jsx` | Solo las compartidas | Horarios y proceso. Contenido estático. |
| GET\|HEAD | `/solicitud/{vehicle}` | `rental.request` | `VehicleCatalogController@requestRental` | — (la firma se valida en el controlador, no con `signed`) | `RequestRental` → `resources/js/Pages/RequestRental.jsx` | `id`, `vehicle` (ficha serializada), `period` {4 campos}, `submitUrl` (URL firmada completa), `resultsUrl`, `days` | **Sin `signature`:** si el vehículo está activo y hay `catalog.period` vigente en sesión, redirige a una URL firmada de 2 h; si no, vuelve a `/` con `notice`. **Con `signature`:** `ReservationRequestController::selectedPeriod()` (403 si la firma fue alterada; vuelve al catálogo si venció) y comprueba disponibilidad. |
| POST | `/solicitud/{vehicle}` | — | `ReservationRequestController@store` | `throttle:10,1` | — (redirect) | Redirige a `/vehiculos?…` con `flash.success` o `flash.notice` | Registra la solicitud (ver [§6.5a](flows.md#a-búsqueda-y-solicitud-de-arriendo-sitio-público)). Valida en línea, sin Form Request. Con un 419, `bootstrap/app.php` redirige a la misma URL con `notice`. |

`{vehicle}` usa *route model binding* con `ResolvesPositiveIntegerRouteKeys`: un ID no numérico o fuera de rango devuelve 404.

### Endpoints de sesión y perfil (personal autenticado)

| Método | URI | Nombre | Controlador@método | Middlewares | Página React | Respuesta | Descripción |
| --- | --- | --- | --- | --- | --- | --- | --- |
| POST | `/session/activity` | `session.activity` | Closure (`routes/web.php:18`) | `auth`, `auth.session` | — | 204 | Lo llama `session-idle.blade.php` para registrar actividad real del personal. `ExpireInactiveSession` actualiza la marca. |
| POST | `/session/idle-logout` | `session.idle-logout` | Closure (`routes/web.php:19`) | `auth`, `auth.session` | — | 204 | Cierra la sesión al vencer el plazo en el navegador. |
| GET\|HEAD | `/profile` | `profile.edit` | Closure (`routes/web.php:26`) | `auth`, `auth.session` | — | Redirect a `filament.admin.auth.profile` | Alias hacia el perfil de Filament. |
| PATCH | `/profile` | `profile.update` | `ProfileController@update` | `auth`, `auth.session` | — | Redirect a `profile.edit` | Heredada de Breeze; usa `ProfileUpdateRequest`. Ninguna página la llama. |

### Autenticación (`routes/auth.php`)

| Método | URI | Nombre | Controlador@método | Middlewares | Página React | Descripción |
| --- | --- | --- | --- | --- | --- | --- |
| GET\|HEAD | `/register` | `register` | Closure | `auth`, `auth.session`, `EnsureAdministrator` | — | Redirige a `EmployeeResource::getUrl('create')`. No hay registro público. |
| GET\|HEAD | `/login` | `login` | Closure | — | — | Redirige a `filament.admin.auth.login`. Es el destino de `auth` para invitados. |
| GET\|HEAD | `/forgot-password` | `password.request` | Closure | — | — | Redirige a `filament.admin.auth.password-reset.request`. |
| GET\|HEAD | `/verify-email` | `verification.notice` | `EmailVerificationPromptController` | `auth`, `auth.session` | `Auth/VerifyEmail` (prop `status`) | Si ya está verificado, va al dashboard. |
| GET\|HEAD | `/verify-email/{id}/{hash}` | `verification.verify` | `VerifyEmailController` | `auth`, `auth.session`, `signed`, `throttle:6,1` | — | Usa `EmailVerificationRequest` (Form Request de Laravel). |
| POST | `/email/verification-notification` | `verification.send` | `EmailVerificationNotificationController@store` | `auth`, `auth.session`, `throttle:6,1` | — | `back()->with('status', 'verification-link-sent')`. |
| GET\|HEAD | `/confirm-password` | `password.confirm` | `ConfirmablePasswordController@show` | `auth`, `auth.session` | `Auth/ConfirmPassword` | Ninguna ruta usa el middleware `password.confirm`. |
| POST | `/confirm-password` | — | `ConfirmablePasswordController@store` | `auth`, `auth.session` | — | Guarda `auth.password_confirmed_at`. |
| PUT | `/password` | `password.update` | `PasswordController@update` | `auth`, `auth.session` | — | `current_password` + `Password::defaults()` + `confirmed`. |
| POST | `/logout` | `logout` | `AuthenticatedSessionController@destroy` | `auth`, `auth.session` | — | Cierra la sesión y redirige a `/`. |

### Rutas de paquetes (vendor)

| Método | URI | Nombre | Origen | Uso |
| --- | --- | --- | --- | --- |
| GET\|HEAD | `/up` | — | Laravel (`health: '/up'`) | Salud. |
| GET\|HEAD | `/storage/{path}` | `storage.local` | Laravel (`config/filesystems.php`, disco `local` con `serve => true`) | Archivos privados mediante URL firmada. |
| PUT | `/storage/{path}` | `storage.local.upload` | Laravel | Subida firmada al disco `local`. |
| GET\|HEAD | `/sanctum/csrf-cookie` | `sanctum.csrf-cookie` | Sanctum | Sin uso. |
| POST | `/livewire-5ee2fd78/update` | `default-livewire.update` | Livewire | Todas las interacciones del panel. |
| POST | `/livewire-5ee2fd78/upload-file` | `livewire.upload-file` | Livewire | Subida temporal (foto del vehículo). |
| GET\|HEAD | `/livewire-5ee2fd78/preview-file/{filename}` | `livewire.preview-file` | Livewire | Vista previa de la subida. |
| GET\|HEAD | `/livewire-5ee2fd78/livewire.js` y otros assets | — | Livewire | JS de Livewire. |
| GET\|HEAD | `/filament/exports/{export}/download`, `/filament/imports/{import}/failed-rows/download` | `filament.exports.download`, `filament.imports.failed-rows.download` | Filament | El proyecto no define exportadores ni importadores. |
| POST | `/_boost/browser-logs` | `boost.browser-logs` | Laravel Boost (dev) | Solo desarrollo. |

## b) Rutas API

**No hay rutas API.** No existe `routes/api.php`, `bootstrap/app.php` no registra `api:` y no hay controladores API, API Resources ni tokens de Sanctum. Lo único relacionado es `shouldRenderJsonWhen($request->is('api/*') || ...)` en `bootstrap/app.php`, que no afecta a ninguna ruta.

| Método | URI | Controlador | Auth | Form Request | API Resource | Descripción |
| --- | --- | --- | --- | --- | --- | --- |
| — | — | — | — | — | — | Sin rutas |

## c) Panel Filament

| Aspecto | Valor | Archivo |
| --- | --- | --- |
| ID / path | `admin` / `/admin` (panel `->default()`) | `app/Providers/Filament/AdminPanelProvider.php` |
| Autenticación | Guard `web` (por defecto); `->login(Login::class)`, `->passwordReset(RequestPasswordReset::class, ResetPassword::class)`, `->profile(EditProfile::class)`. Sin registro ni verificación de correo en el panel. | Ídem + `app/Filament/Auth/*` |
| Middleware | Ver [§4.2](request-lifecycle.md#panel-filament-admin) | Ídem |
| `canAccessPanel()` | `$panel->getId() === 'admin' && $this->is_active && in_array($this->role, ['admin', 'employee'], true)` | `app/Models/User.php` |
| URL "home" de la marca | `route('home')` (sitio público) | `AdminPanelProvider` |

### Rutas del panel

| Método | URI | Nombre | Clase |
| --- | --- | --- | --- |
| GET | `/admin` | `filament.admin.pages.dashboard` | `Filament\Pages\Dashboard` |
| GET | `/admin/login` | `filament.admin.auth.login` | `App\Filament\Auth\Login` |
| POST | `/admin/logout` | `filament.admin.auth.logout` | `Filament\Auth\Http\Controllers\LogoutController` |
| GET | `/admin/password-reset/request` | `filament.admin.auth.password-reset.request` | `App\Filament\Auth\RequestPasswordReset` |
| GET | `/admin/password-reset/reset` | `filament.admin.auth.password-reset.reset` | `App\Filament\Auth\ResetPassword` (+ `ValidateSignature`) |
| GET | `/admin/profile` | `filament.admin.auth.profile` | `App\Filament\Auth\EditProfile` |
| GET | `/admin/reportes-estadisticos` | `filament.admin.pages.reportes-estadisticos` | `App\Filament\Pages\StatisticalReports` |
| GET | `/admin/reservation-requests` | `filament.admin.resources.reservation-requests.index` | `ListReservationRequests` |
| GET | `/admin/reservation-requests/history` | `….reservation-requests.history` | `ReservationRequestHistory` |
| GET | `/admin/reservation-requests/{record}` | `….reservation-requests.view` | `ViewReservationRequest` |
| GET | `/admin/rentals` | `….rentals.index` | `ListRentals` |
| GET | `/admin/rentals/history` | `….rentals.history` | `RentalHistory` |
| GET | `/admin/vehicles` | `….vehicles.index` | `ListVehicles` |
| GET | `/admin/vehicles/create` | `….vehicles.create` | `CreateVehicle` |
| GET | `/admin/vehicles/{record}/edit` | `….vehicles.edit` | `EditVehicle` |
| GET | `/admin/maintenances` | `….maintenances.index` | `ListMaintenances` |
| GET | `/admin/maintenances/history` | `….maintenances.history` | `MaintenanceHistory` |
| GET | `/admin/customers` | `….customers.index` | `ListCustomers` |
| GET | `/admin/customers/{record}` | `….customers.view` | `ViewCustomer` |
| GET | `/admin/customers/{record}/edit` | `….customers.edit` | `EditCustomer` |
| GET | `/admin/employees` | `….employees.index` | `ListEmployees` |
| GET | `/admin/employees/create` | `….employees.create` | `CreateEmployee` |
| GET | `/admin/employees/{record}/edit` | `….employees.edit` | `EditEmployee` |
| GET | `/admin/activity-logs` | `….activity-logs.index` | `ManageActivityLogs` |

Todas las acciones (aprobar, entregar, programar, etc.) viajan por `POST /livewire-*/update`; no tienen ruta propia.

### Resources

| Resource | Modelo | Archivo | Páginas | Relation managers | Acciones personalizadas | Filtros / búsqueda | Quién tiene acceso |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Solicitudes de arriendo | `ReservationRequest` | `app/Filament/Resources/ReservationRequests/ReservationRequestResource.php` | `ListReservationRequests` (solo `pending`), `ReservationRequestHistory` (`approved`/`rejected`), `ViewReservationRequest` (infolist) | — | `approve` ("Aceptar"), `reject` ("Rechazar", con motivo). Están en la tabla y en la cabecera de la vista. `history`/`pending` para navegar. | `SelectFilter status` (se anula en la lista de pendientes con `filters([])`). Búsqueda por nombre, apellido, RUT normalizado, marca, modelo y patente. | Todo el personal (sin policy). `canCreate`, `canEdit`, `canDelete` y `canDeleteAny` → `false`. |
| Gestión de arriendos | `Rental` | `app/Filament/Resources/Rentals/RentalResource.php` | `ListRentals` (`reserved`/`active`), `RentalHistory` (`completed`/`cancelled`) | — | `start` ("Registrar entrega"), `complete` ("Finalizar arriendo"), `cancelBeforePickup` ("Registrar cancelación solicitada", con motivo), `closeReservation` ("Cerrar reserva sin retiro") | Sin filtros. Búsqueda por nombre, apellido, RUT normalizado, marca, modelo y patente. | Todo el personal. Sin crear, editar ni borrar. |
| Gestionar vehículos | `Vehicle` | `app/Filament/Resources/Vehicles/VehicleResource.php` | `ListVehicles` (página propia con vista Blade de tarjetas), `CreateVehicle`, `EditVehicle` | `VehicleMaintenancesRelationManager` ("Historial técnico", solo lectura) | En `EditVehicle`: `maintenance` ("Poner en mantención") y `completeMaintenance` ("Finalizar mantención"), de `VehicleMaintenanceActions::make()` | Búsqueda Livewire `$search` (`#[Url]`) con `Vehicle::scopeSearch()` | Todo el personal. Sin borrado. |
| Mantenimiento | `Maintenance` | `app/Filament/Resources/Maintenances/MaintenanceResource.php` | `ListMaintenances` (`scheduled`/`in_progress`), `MaintenanceHistory` (`completed`/`cancelled`) | — | Fila: `complete`, `cancel`. Cabecera: `schedule` ("Programar mantención") y `history` | Búsqueda por patente (normalizada), título y descripción | Todo el personal. Sin crear, editar ni borrar con CRUD estándar. |
| Gestionar clientes | `Customer` | `app/Filament/Resources/Customers/CustomerResource.php` | `ListCustomers`, `ViewCustomer`, `EditCustomer` | `ObservationsRelationManager` (crear y ver) | `CustomerResource::deleteAction()` (borrado lógico) en la tabla y en la edición | Búsqueda combinada nombre, apellido, correo, teléfono y RUT normalizado | `CustomerPolicy`: personal activo; `view`, `update` y `delete` solo si el cliente no está eliminado; sin `create`, `deleteAny` ni `forceDelete`. |
| Gestionar empleados | `User` (`role = 'employee'`) | `app/Filament/Resources/Employees/EmployeeResource.php` (slug `employees`) | `ListEmployees`, `CreateEmployee`, `EditEmployee` | — | `unlink` ("Desvincular empleado") en la tabla y en la edición | `SelectFilter is_active`. Búsqueda por nombre, apellido y correo | **Solo administrador** (`canViewAny()` → `isAdministrator()`); `canEdit` solo sobre empleados. |
| Registro de actividad | `ActivityLog` | `app/Filament/Resources/ActivityLogs/ActivityLogResource.php` | `ManageActivityLogs` (`ListRecords`) | — | Ninguna (`recordActions([])`, `toolbarActions([])`, `recordUrl(null)`) | `SelectFilter action` y `SelectFilter subject_type` | **Solo administrador**. Solo lectura. |

### Pages y Widgets personalizados

| Clase | Tipo | Ruta / ubicación | Acceso | Descripción |
| --- | --- | --- | --- | --- |
| `Filament\Pages\Dashboard` | Page (Filament) | `/admin` | Personal | Solo muestra `AccountWidget`. |
| `App\Filament\Pages\StatisticalReports` | Page | `/admin/reportes-estadisticos`, vista `resources/views/filament/pages/statistical-reports.blade.php` | `canAccess()`: personal activo | Reporte mensual de arriendos `active` y `completed` por fecha de inicio (`MonthlyRentalReport::forMonth()`). |
| `App\Filament\Auth\Login`, `RequestPasswordReset`, `ResetPassword`, `EditProfile` | Pages de auth | `/admin/login`, `/admin/password-reset/*`, `/admin/profile` | Invitados / personal | Ver [§10](auth.md). |
| `Filament\Widgets\AccountWidget` | Widget | Dashboard | Personal | Saludo y cierre de sesión. |
| `App\Filament\Widgets\Reports\VehicleRentalsChart` | `ChartWidget` (barra horizontal) | Insertado con `@livewire` en el reporte | `StatisticalReports::canAccess()` | Diez vehículos con más arriendos del mes. `$isDiscovered = false`, sin polling. |
| `App\Filament\Widgets\Reports\CategoryRentalsChart` | `ChartWidget` (torta) | Ídem | Ídem | Distribución por categoría. |
