# 10. Autenticación y autorización

[← Volver al índice](ARCHITECTURE.md)

## 10.1 Sistema de autenticación

| Pieza | Implementación |
| --- | --- |
| Origen | Scaffolding de **Laravel Breeze** (React), reemplazado casi por completo por la **autenticación de Filament**. No hay Jetstream ni Fortify. Sanctum está instalado pero no se usa. |
| Guard | Uno solo: `web` (sesión, provider Eloquent `users`). `config/auth.php` sin cambios. |
| Sesión | `SESSION_DRIVER=database`, `SESSION_LIFETIME=15` (minutos), `http_only` y `same_site=lax` por defecto. `SESSION_SECURE_COOKIE` sin definir en `.env.example`. |
| Hash | bcrypt (`BCRYPT_ROUNDS=12`; `4` en pruebas). Cast `password => 'hashed'` en `User`. |
| Registro público | **No existe.** `GET /register` exige administrador y redirige a crear empleado. |
| Usuarios del sitio público | No se autentican. |

### Rutas de autenticación

| Función | Ruta efectiva | Implementación |
| --- | --- | --- |
| Login | `/admin/login` (`/login` redirige aquí) | `App\Filament\Auth\Login`: oculta "Recordarme" (`hidden()->dehydrated(false)`) y muestra `session('status')` como subtítulo. |
| Logout | `POST /admin/logout` (Filament) y `POST /logout` (Breeze) | `LogoutController` de Filament / `AuthenticatedSessionController::destroy`. |
| Solicitar recuperación | `/admin/password-reset/request` (`/forgot-password` redirige aquí) | `App\Filament\Auth\RequestPasswordReset` |
| Restablecer | `/admin/password-reset/reset` (firmada) | `App\Filament\Auth\ResetPassword` |
| Perfil | `/admin/profile` (`/profile` redirige aquí) | `App\Filament\Auth\EditProfile` |
| Rutas Breeze residuales | `PATCH /profile`, `PUT /password`, `/verify-email*`, `/email/verification-notification`, `/confirm-password` | `app/Http/Controllers/Auth/*`, `ProfileController`. Funcionan y tienen pruebas, pero la interfaz no las usa (ver [§15](technical-notes.md)). |

### Recuperación de contraseña

1. `RequestPasswordReset::request()` limita a **2 intentos por minuto** por IP y correo (`rateLimit(2)` + `getRateLimitKey()` con `sha256` del correo normalizado) y mantiene el throttle propio del broker (`throttle => 60` s en `config/auth.php`).
2. Solo envía el enlace si el usuario existe **y** `canAccessPanel()` es verdadero (activo y con rol válido).
3. La notificación `Filament\Auth\Notifications\ResetPassword` **va a la cola** (`ShouldQueue`): sin un worker no se envía. La URL incluye `user_id`.
4. La respuesta es **uniforme** ("Si el correo corresponde a una cuenta…") tanto si se envió, como si el correo no existe o hubo throttle. El resultado real se registra con `Log::info('Password reset request processed.', ['broker_status' => …])`.
5. `ResetPassword` exige `user_id` numérico en la URL (`#[Locked]`) y lo agrega a las credenciales (`'id' => $this->userId`), de modo que el token solo sirve para esa cuenta.
6. El evento `PasswordReset` → `SessionRevoker::revoke()` borra **todas** las filas de `sessions` del usuario (solo con el driver `database`).
7. Los tokens caducan a los 60 minutos (`config/auth.php`).

<a id="expiración-de-sesión"></a>
### Expiración de sesión

| Capa | Mecanismo |
| --- | --- |
| Servidor | `ExpireInactiveSession` (grupo `web` y panel): 15 min sin actividad real → logout, invalidación y regeneración del token. "Recordarme" está prohibido: cualquier sesión que venga de esa cookie se cierra. |
| Navegador | `resources/views/filament/session-idle.blade.php` (render hook del panel): escucha interacciones reales (`event.isTrusted`), las reporta a `POST /session/activity`, sincroniza pestañas con `localStorage` (clave derivada del ID de sesión) y, al vencer el plazo, llama a `POST /session/idle-logout` y redirige a `/admin/login`. No hay latido en segundo plano. |
| Cambio de contraseña | `AuthenticateSession` (Laravel y Filament) invalida las demás sesiones si cambia el hash de la contraseña. |
| Desvinculación | `EmployeeManagement::unlink()` pone `is_active = false`, borra el `remember_token` y revoca las sesiones. |

Pruebas: `tests/Feature/SessionSecurityTest.php` y `tests/js/session-idle.test.cjs`.

## 10.2 Roles, permisos, policies y gates

**No se usa Spatie Permission ni ningún paquete de permisos.** Hay dos roles en la columna `users.role` (`CHECK` `admin` | `employee`) y el indicador `is_active`. Tampoco hay `Gate::define`.

| Mecanismo | Archivo | Qué protege |
| --- | --- | --- |
| `User::canAccessPanel()` | `app/Models/User.php` | Entrada a todo el panel `admin`: activo y rol `admin` o `employee`. |
| `User::isAdministrator()` | Ídem | Usado por `EmployeeResource`, `ActivityLogResource`, `UserPolicy`, `EmployeeManagement` y `EnsureAdministrator`. |
| `EnsureAdministrator` | `app/Http/Middleware/EnsureAdministrator.php` | `GET /register`. |
| `CustomerPolicy` | `app/Policies/CustomerPolicy.php` | `CustomerResource` (Filament consulta la policy). `viewAny`: personal activo; `view`, `update` y `delete`: ídem y cliente no eliminado; `create`, `deleteAny`, `forceDelete` y `forceDeleteAny`: `false`. |
| `CustomerObservationPolicy` | `app/Policies/CustomerObservationPolicy.php` | `ObservationsRelationManager`. `viewAny`/`create`: personal activo; `view`: cliente no eliminado; `update`/`delete`: `false` (las observaciones son inmutables). La creación también exige `CustomerResource::canEdit($owner)` (`authorize()` + `abort_unless` en `mutateDataUsing`). |
| `UserPolicy` | `app/Policies/UserPolicy.php` | `viewAny`/`create`: administrador; `update`: administrador y destino `employee`; `delete`/`deleteAny`: `false`. `EmployeeResource` sobrescribe esos mismos `can*()` con la misma lógica, así que la policy es redundante. ⚠️ Por confirmar si Filament la consulta en algún punto no cubierto por los `can*()` del recurso. |
| `can*()` estáticos en Resources | `VehicleResource`, `ReservationRequestResource`, `RentalResource`, `MaintenanceResource`, `ActivityLogResource`, `EmployeeResource` | Bloquean crear, editar y borrar donde no corresponde, y restringen Empleados y Registro de actividad al administrador. |
| `StatisticalReports::canAccess()` y `canView()` de los widgets | `app/Filament/Pages/StatisticalReports.php`, `app/Filament/Widgets/Reports/*` | Personal activo. |
| `abort_unless(..., 403)` en hooks | `CreateEmployee`, `EditEmployee`, `ObservationsRelationManager`, `EmployeeManagement` | Defensa en profundidad dentro de los propios hooks. |

**Recursos sin policy** (`Vehicle`, `ReservationRequest`, `Rental`, `Maintenance`): Filament permite el acceso a cualquier usuario del panel cuando no existe policy, salvo lo que niegan los `can*()` del Resource. En la práctica, empleados y administradores tienen los mismos permisos sobre la operación diaria.

### Matriz de acceso resumida

| Área | Visitante | Empleado | Administrador |
| --- | --- | --- | --- |
| Catálogo y solicitud pública | ✔ | ✔ | ✔ |
| Panel `/admin` | ✘ | ✔ | ✔ |
| Solicitudes, arriendos, vehículos, mantenciones | ✘ | ✔ | ✔ |
| Clientes y observaciones | ✘ | ✔ (sin crear ni borrar en forma permanente) | ✔ (ídem) |
| Reportes | ✘ | ✔ | ✔ |
| Gestionar empleados | ✘ | ✘ | ✔ (solo cuentas `employee`) |
| Registro de actividad | ✘ | ✘ | ✔ (solo lectura) |
| Crear administradores | ✘ | ✘ | ✘ desde la interfaz (solo consola/tinker) |

## 10.3 Cómo llegan los permisos al frontend React

**No llegan.** El sitio React es público y `HandleInertiaRequests::share()` no envía `auth.user`, roles ni permisos. El commit `8093d86` eliminó a propósito el usuario autenticado de las props públicas. React no muestra contenido condicionado por rol; el único enlace al panel es «Acceso del personal» (`route('filament.admin.auth.login')` en `Navbar.jsx`).

En Filament la autorización se resuelve en el servidor: la navegación, las páginas y las acciones se ocultan o se rechazan según los métodos anteriores.

## 10.4 Auditoría de accesos

`AppServiceProvider` registra en `activity_logs`:

| Evento | `action` | Actor |
| --- | --- | --- |
| `Illuminate\Auth\Events\Login` | `login.succeeded` | El usuario |
| `Illuminate\Auth\Events\Failed` | `login.failed` | `null` (el sujeto es el usuario si el correo existe) |
| `Illuminate\Auth\Events\Logout` | `logout` | El usuario |

`ActivityObserver` agrega `created`, `updated`, `deleted` y `restored` de los 11 modelos, con el ID del actor (`auth()->id()`). Solo guarda **nombres** de campos modificados, nunca valores (para no registrar datos de contacto). Cuando se borra una cuenta, `actor_id` pasa a `NULL` (`nullOnDelete`), pero `actor_id_at_event` conserva el ID y la tabla muestra "Cuenta eliminada · ID n".
