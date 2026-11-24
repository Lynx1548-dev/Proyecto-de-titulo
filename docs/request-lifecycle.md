# 4. Ciclo de arranque y ciclo de vida de una petición

[← Volver al índice](ARCHITECTURE.md)

## 4.1 Del `index.php` al router

```mermaid
sequenceDiagram
    autonumber
    participant N as Servidor web (docroot public/)
    participant I as public/index.php
    participant B as bootstrap/app.php
    participant P as Providers
    participant K as HTTP Kernel
    participant R as Router

    N->>I: Petición HTTP
    I->>I: Modo mantenimiento (storage/framework/maintenance.php) y vendor/autoload.php
    I->>B: require bootstrap/app.php
    B->>B: Application::configure()<br/>withRouting(web, commands, health: /up)<br/>withMiddleware()<br/>withExceptions()
    B-->>I: $app
    I->>K: $app->handleRequest(Request::capture())
    K->>P: register() + boot() de bootstrap/providers.php y de los paquetes autodescubiertos
    Note over P: AppServiceProvider: Vite::prefetch, ActivityObserver, listeners de auth<br/>AdminPanelProvider: panel 'admin' y sus rutas<br/>Filament, Livewire, Inertia, Ziggy, Sanctum, Boost/Pail (dev)…
    K->>K: Middleware global
    K->>R: Despacho
    R->>R: Middleware del grupo de la ruta + middleware de la ruta
    R-->>K: Respuesta (Inertia, redirect, Livewire, JSON)
    K-->>N: Respuesta + middleware terminables
```

- `bootstrap/app.php` registra `routes/web.php` (que incluye `routes/auth.php`), `routes/console.php` como comandos y la ruta de salud `/up`. **No registra rutas API ni canales.**
- `bootstrap/providers.php` agrega `App\Providers\AppServiceProvider` y `App\Providers\Filament\AdminPanelProvider`. `composer.json` no excluye paquetes del autodescubrimiento (`"dont-discover": []`).
- `AppServiceProvider::register()` está vacío. `boot()`:
  1. `Vite::prefetch(concurrency: 3)`: precarga los chunks de Vite.
  2. Registra `ActivityObserver` en `User`, `Customer`, `CustomerObservation`, `Vehicle`, `ReservationRequest`, `Rental`, `Maintenance`, `Brand`, `VehicleCategory`, `VehicleModel` y `VehicleVersion`.
  3. Escucha `Login`, `Failed` y `Logout` para auditar los accesos, y `PasswordReset` para revocar las sesiones del usuario (`SessionRevoker`).

## 4.2 Middleware

### Globales (todas las peticiones)

Son los predeterminados de Laravel 13 (`Illuminate\Foundation\Configuration\Middleware::getGlobalMiddleware()`). El proyecto no agrega ninguno:

`ValidatePathEncoding` → `InvokeDeferredCallbacks` → `TrustProxies` → `HandleCors` → `PreventRequestsDuringMaintenance` → `ValidatePostSize` → `TrimStrings` → `ConvertEmptyStringsToNull`.

`TrustHosts` no está activo porque no se llama a `trustHosts()`. Ver [§15](technical-notes.md).

### Grupo `web` (rutas de `routes/web.php` y `routes/auth.php`, y Livewire)

| Orden | Middleware | Origen |
| --- | --- | --- |
| 1 | `Illuminate\Cookie\Middleware\EncryptCookies` | Laravel |
| 2 | `Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse` | Laravel |
| 3 | `Illuminate\Session\Middleware\StartSession` | Laravel |
| 4 | `Illuminate\View\Middleware\ShareErrorsFromSession` | Laravel |
| 5 | `Illuminate\Foundation\Http\Middleware\PreventRequestForgery` (CSRF) | Laravel |
| 6 | `Illuminate\Routing\Middleware\SubstituteBindings` | Laravel |
| 7 | `App\Http\Middleware\ExpireInactiveSession` | `bootstrap/app.php` (`web(append:)`) |
| 8 | `App\Http\Middleware\HandleInertiaRequests` | `bootstrap/app.php` |
| 9 | `Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets` | `bootstrap/app.php` |

El grupo `api` no se usa.

### Panel Filament (`/admin/*`)

Las rutas del panel **no** usan el grupo `web`. `AdminPanelProvider::panel()` declara su propia pila:

| Middleware | Tipo |
| --- | --- |
| `Filament\Http\Middleware\SetUpPanel:admin` | Lo agrega Filament |
| `EncryptCookies`, `AddQueuedCookiesToResponse`, `StartSession` | `->middleware([...])` |
| `Filament\Http\Middleware\AuthenticateSession` | `->middleware([...])`: invalida la sesión si cambia el hash de la contraseña |
| `ShareErrorsFromSession`, `PreventRequestForgery`, `SubstituteBindings` | `->middleware([...])` |
| `Filament\Http\Middleware\DisableBladeIconComponents`, `DispatchServingFilamentEvent` | `->middleware([...])` |
| `Filament\Http\Middleware\Authenticate` | `->authMiddleware([...], isPersistent: true)`: también en las peticiones Livewire del panel |
| `App\Http\Middleware\ExpireInactiveSession` | `->authMiddleware([...])` |

Las páginas de invitado (`admin/login`, `admin/password-reset/*`) no llevan `Authenticate` ni `ExpireInactiveSession`. `admin/password-reset/reset` agrega `ValidateSignature`.

`HandleInertiaRequests` no corre en el panel. Sí corre en `POST /livewire-*/update`, porque ese endpoint usa el grupo `web`, pero no hace nada en peticiones que no traen `X-Inertia`.

### Alias y middleware por ruta

| Alias / clase | Clase | Dónde se usa |
| --- | --- | --- |
| `auth` | `Illuminate\Auth\Middleware\Authenticate` | Grupos de `routes/web.php` y `routes/auth.php` |
| `auth.session` | `Illuminate\Session\Middleware\AuthenticateSession` | Ídem |
| `throttle:10,1` | `ThrottleRequests` | `POST /solicitud/{vehicle}` |
| `throttle:6,1` | `ThrottleRequests` | Verificación de correo |
| `signed` | `ValidateSignature` | `GET /verify-email/{id}/{hash}` |
| `EnsureAdministrator::class` (sin alias) | `App\Http\Middleware\EnsureAdministrator` | `GET /register` |

No se definen alias propios. Los alias son los predeterminados de Laravel.

### `ExpireInactiveSession`

`app/Http/Middleware/ExpireInactiveSession.php`, cuando hay un usuario autenticado:

1. Lee `auth.last_user_activity` de la sesión.
2. Si pasaron `config('session.lifetime') * 60` segundos o la sesión vino de una cookie "recordarme" (`Auth::viaRemember()`), cierra la sesión, la invalida y regenera el token. Responde `401` JSON (`{message, redirect}`) si la petición es JSON o Livewire, o redirige a `filament.admin.auth.login` con `status`.
3. Si no, actualiza la marca de tiempo **salvo** en peticiones Livewire (`X-Livewire` o `livewire*`), para que los refrescos en segundo plano no mantengan viva la sesión.

Esto se complementa con `resources/views/filament/session-idle.blade.php`, que se inyecta en el panel con `PanelsRenderHook::BODY_END` (ver [§10](auth.md#expiración-de-sesión)).

<a id="handleinertiarequests"></a>
## 4.3 `HandleInertiaRequests`

Archivo: `app/Http/Middleware/HandleInertiaRequests.php` (extiende `Inertia\Middleware` 2.0.27).

| Elemento | Valor |
| --- | --- |
| Vista raíz | `protected $rootView = 'app'` → `resources/views/app.blade.php` |
| Versión de assets | `parent::version()`: `xxh128` de `public/build/manifest.json` (o de `ASSET_URL` si existe); `null` sin build. Si cambia, Inertia fuerza una recarga completa (409). |
| Errores | `withAllErrors = false`: un solo mensaje por campo. |

**Props compartidas (`share()`), todas:**

| Prop | Origen | Evaluación |
| --- | --- | --- |
| `errors` | `parent::share()` → `Inertia::always(...)`: errores de validación de la sesión (bolsa `default`) | Siempre, incluso en recargas parciales |
| `flash.success` | `session('success')` | Closure perezosa |
| `flash.notice` | `session('notice')` | Closure perezosa |

**No se comparten** `auth.user`, permisos ni la configuración de Ziggy. El commit `8093d86` ("stop sharing staff accounts with public pages") quitó el usuario autenticado de las props públicas. Ziggy llega por la directiva `@routes` de la vista raíz (ver [§7](frontend.md#72-generación-de-urls)).

Además de las compartidas, `Navbar.jsx` lee `props.resultsUrl` cuando la página la envía (`RequestRental`).

## 4.4 Manejo de excepciones (`withExceptions`)

`bootstrap/app.php` configura tres comportamientos:

1. **JSON:** `shouldRenderJsonWhen(fn ($request) => $request->is('api/*') || $request->expectsJson())`.
2. **`ValidationException` con UTF-8 inválido:** si `json_encode($request->input())` falla, vacía la entrada de la petición antes de volver atrás. Así, flashear el "old input" no rompe la sesión JSON ni se pierden los errores.
3. **CSRF expirado (419) en `POST /solicitud/*`:** en lugar de la página 419, redirige a la misma URL firmada con `notice` ("Tu sesión expiró. Revisa tus datos y vuelve a enviar la solicitud.").

El resto usa el manejador por defecto de Laravel. No hay vistas `resources/views/errors/*` ni páginas de error en React. Los textos de error se traducen en `lang/es.json`. Detalle por tipo de error en [§6.6](flows.md#66-manejo-de-errores).
