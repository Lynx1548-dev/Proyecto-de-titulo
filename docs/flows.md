# 6. Flujos de peticiones

[← Volver al índice](ARCHITECTURE.md)

## 6.1 Visita Inertia inicial frente a visita posterior

### Visita inicial (carga completa)

```mermaid
sequenceDiagram
    autonumber
    participant B as Navegador
    participant MW as Grupo web<br/>HandleInertiaRequests
    participant C as VehicleCatalogController@index
    participant V as resources/views/app.blade.php
    participant JS as resources/js/app.jsx

    B->>MW: GET /vehiculos?start_date=…&end_date=…&start_time=…&end_time=… (sin X-Inertia)
    MW->>MW: share(): errors, flash.success, flash.notice
    MW->>C: index(Request)
    C->>C: abortIfPeriodExpired(), validate(), RentalPeriod::validate()<br/>Vehicle::availableBetween()->paginate(9)<br/>URL::temporarySignedRoute('rental.request', +2 h) por vehículo
    C-->>MW: Inertia::render('Vehicles', props)
    MW->>V: Sin X-Inertia → renderiza la vista raíz con $page
    V-->>B: HTML: @routes (Ziggy), @viteReactRefresh,<br/>@vite(app.jsx + Pages/Vehicles.jsx), @inertiaHead,<br/>@inertia → div#app data-page="{component, props, url, version}"
    B->>JS: Carga el bundle
    JS->>JS: createInertiaApp(): lee data-page<br/>resolvePageComponent('./Pages/Vehicles.jsx')
    JS-->>B: createRoot(el).render(App)
```

### Visita posterior (XHR)

```mermaid
sequenceDiagram
    autonumber
    participant R as React (useForm.get / Link / router)
    participant MW as HandleInertiaRequests
    participant C as Controlador

    R->>MW: GET /vehiculos?…<br/>X-Inertia: true · X-Inertia-Version: hash · X-Requested-With
    alt El hash de public/build/manifest.json cambió
        MW-->>R: 409 + X-Inertia-Location → recarga completa
    else Versión vigente
        MW->>C: Despacho normal
        C-->>MW: Inertia::render('Vehicles', props)
        MW-->>R: 200 JSON {component, props, url, version} + header X-Inertia
        R->>R: Cambia el componente, aplica preserveState y preserveScroll<br/>y actualiza el historial
    end
```

- `PeriodSearch.jsx` y `FilterCard.jsx` envían `get('/vehiculos', { preserveState, preserveScroll })`. `transform()` arma la consulta combinando el período y los filtros.
- `Vehicles.jsx` escucha `router.on('start')` y `router.on('finish')` para atenuar los resultados mientras cargan.
- Las tarjetas (`CarCard.jsx`) enlazan con `<Link href={requestUrl}>` a la URL firmada intacta.

## 6.2 Envío de formulario con `useForm`

El proyecto **no usa Form Requests** en el flujo público: `ReservationRequestController::store()` valida con `$request->validate()` y mensajes en español. El único Form Request es `ProfileUpdateRequest`, para la ruta heredada `PATCH /profile`.

```mermaid
sequenceDiagram
    autonumber
    participant F as RequestRental.jsx (useForm)
    participant S as POST /solicitud/{vehicle}<br/>throttle:10,1 · CSRF · HandleInertiaRequests
    participant RC as ReservationRequestController@store
    participant DB as PostgreSQL
    participant Q as Cola database

    F->>F: useForm({nombre, apellido, rut, correo, telefono, direccion})<br/>formatRutInput() formatea el RUT mientras se escribe
    F->>S: post(submitUrl, {preserveScroll: 'errors'}) (submitUrl = URL firmada completa)
    S->>RC: store(Request, Vehicle)
    RC->>RC: selectedPeriod(): firma (403), retiro vencido (redirect '/' + notice),<br/>RentalPeriod::validate(), enlace vencido (redirect al catálogo + notice)
    RC->>DB: isAvailable() → availableBetween()
    alt No disponible
        RC-->>F: redirect al catálogo + flash.notice
    end
    RC->>RC: $request->validate(nombre, apellido, rut + módulo 11, correo, telefono, direccion)
    alt Validación falla
        RC-->>S: ValidationException → redirect back (Referer = URL firmada) con errors en sesión
        S-->>F: GET de la página → props.errors (compartida)
        F->>F: useForm.errors → CustomerForm marca aria-invalid<br/>useEffect enfoca #period-error o el primer [aria-invalid]
    else Validación correcta
        RC->>DB: BEGIN · SELECT vehicles … FOR UPDATE · isAvailable() otra vez
        RC->>DB: ¿Existe una solicitud pending idéntica (vehículo, RUT, fechas y horas)? → no duplica
        RC->>DB: INSERT reservation_requests (status pending) → ActivityObserver
        RC->>Q: Mail::queue(ReservationRequestStatusMail RECEIVED) (afterCommit)
        RC->>DB: NotificationFacade::sendNow(personal activo, notificación de Filament)
        RC->>DB: COMMIT
        RC-->>F: redirect /vehiculos?… + flash.success "Solicitud recibida…"
        F->>F: Inertia sigue el redirect → Vehicles + FlashMessages
    end
```

Casos especiales:

- **CSRF expirado (419):** `bootstrap/app.php` redirige a `$request->fullUrl()` con `notice`. El formulario se recarga y la firma decide a dónde vuelve el cliente.
- **UTF-8 inválido en la entrada:** se descarta el "old input" para no corromper la sesión (ver [§4.4](request-lifecycle.md#44-manejo-de-excepciones-withexceptions)).
- **Formularios GET** (`PeriodSearch`, `FilterCard`): si `/vehiculos` falla la validación, Laravel redirige al *referer*. Para los marcadores antiguos, `index()` reescribe el referer a `/` con `?bookmark=1`. Los componentes cargan `initialErrors` con `setError()` al montarse.

## 6.3 Partial reloads, lazy props y deferred props

**No se usan.** No hay `only`/`except` en las visitas, ni `Inertia::defer()`, `Inertia::optional()`/`lazy()`, `merge`, `once`, polling, prefetch de Inertia ni scroll infinito. Lo más cercano:

- `errors` se envía con `Inertia::always()` (lo hace la clase base del middleware).
- `flash.success` y `flash.notice` son closures que se evalúan por petición.
- `Vite::prefetch(concurrency: 3)` en `AppServiceProvider` precarga **assets** de Vite, no props.

## 6.4 Operación CRUD desde Filament (editar un vehículo)

```mermaid
sequenceDiagram
    autonumber
    participant UI as Navegador (formulario de Filament)
    participant LW as POST /livewire-*/update<br/>web + Authenticate (persistente) + ExpireInactiveSession
    participant P as EditVehicle (EditRecord)
    participant F as VehicleForm (reglas)
    participant M as Brand / VehicleCategory / VehicleModel / VehicleVersion
    participant V as Vehicle
    participant O as ActivityObserver → ActivityRecorder
    participant DB as PostgreSQL

    UI->>LW: wire:submit save
    LW->>P: save()
    P->>P: authorizeAccess() (canEdit)
    P->>DB: BEGIN ($hasDatabaseTransactions = true)
    P->>F: form->getState(): required, maxLength, año ≤ actual,<br/>patente normalizada + scopedUnique (expresión del índice),<br/>FileUpload (jpeg/png/webp ≤ 5 MB, disco public, directorio vehicles)
    P->>P: mutateFormDataBeforeSave(): is_disabled → is_active
    P->>M: Brand::findOrCreateByName(), VehicleCategory::firstOrCreate(),<br/>VehicleModel::firstOrCreate() (si el modelo tiene otra categoría → ValidationException),<br/>VehicleVersion::firstOrCreateForSpecifications()
    M->>O: created (si se crean registros nuevos)
    P->>V: handleRecordUpdate(): update(vehicle_version_id, year, license_plate, daily_rate, is_active, image)
    V->>V: Mutator licensePlate(): normalizeLicensePlate()
    V->>DB: UPDATE vehicles
    V->>O: updated → activity_logs (solo nombres de campos)<br/>trigger fill_activity_log_actor_id_at_event
    alt UniqueConstraintViolationException (patente tomada en paralelo)
        P->>P: rejectConcurrentLicensePlate(): restaura atributos y borra la foto recién subida<br/>→ ValidationException en data.license_plate
        P->>DB: ROLLBACK
    else OK
        P->>DB: COMMIT
        P-->>UI: Notificación "Vehículo actualizado" + redirect a /admin/vehicles
    end
```

`CreateVehicle` sigue el mismo flujo con `mutateFormDataBeforeCreate()` y `handleRecordCreation()`. `EditVehicle::mutateFormDataBeforeFill()` reconstruye los campos virtuales (`brand`, `model`, `category`, `transmission`, `fuel_type`, `passenger_capacity`, `luggage_capacity`, `is_disabled`) a partir de la versión.

Las demás operaciones del panel **no son CRUD estándar**. Son acciones de Filament que llaman a un servicio dentro de `ReservationRequestResource::runWorkflow()`, que convierte una `ValidationException` en una notificación de error (ver [§8](filament.md#acciones-y-flujos)).

## 6.5 Flujos de negocio clave

### a) Búsqueda y solicitud de arriendo (sitio público)

```mermaid
sequenceDiagram
    autonumber
    actor U as Visitante
    participant H as / (Home)
    participant L as /vehiculos (Vehicles)
    participant RQ as /solicitud/{vehicle}
    participant ST as POST /solicitud/{vehicle}
    actor E as Personal

    U->>H: Elige retiro y devolución (PeriodSearch.jsx)<br/>horas cada 30 min según el día
    H->>L: GET /vehiculos con el período
    L->>L: RentalPeriod::validate(): futuro, no feriado, retiro no en domingo,<br/>horario (L-V 9–18, S 9–14, D 8–21), devolución posterior al retiro
    L-->>U: Vehículos disponibles + request_url firmado (2 h)
    U->>RQ: Clic en "Solicitar arriendo"
    RQ->>RQ: selectedPeriod() + isAvailable()
    RQ-->>U: Formulario con resumen y total estimado (días × tarifa)
    U->>ST: Envía sus datos
    ST-->>U: Redirect a resultados + "Solicitud recibida…"
    ST-->>U: Correo "Solicitud de arriendo recibida" (cola)
    ST-->>E: Notificación en la campana de Filament "Nueva solicitud de arriendo"
```

Regla de disponibilidad (`Vehicle::scopeAvailableBetween()` en `app/Models/Vehicle.php`): el vehículo está activo y además:

- no tiene arriendos `reserved`/`active` que se superpongan con el período **o estén atrasados** (`Rental::scopeOverdue()`);
- no tiene arriendos `completed` devueltos el mismo día de inicio, durante el período, o dentro de las 2 horas de limpieza previas al retiro;
- no tiene mantenciones que bloqueen: `in_progress`, o `scheduled` con `due_on` ≤ fecha de devolución (`Maintenance::scopeBlocking()`).

### b) Aprobación de solicitud → arriendo reservado

```mermaid
sequenceDiagram
    autonumber
    actor E as Personal
    participant A as Acción approve<br/>(ReservationRequestResource::workflowActions)
    participant W as RentalWorkflow::approve()
    participant DB as PostgreSQL
    participant Q as Cola

    E->>A: "Aceptar" (confirmación)
    A->>W: runWorkflow(fn () => approve($record, auth()->id()))
    W->>DB: BEGIN · lock vehicles · lock reservation_requests
    W->>W: ensure status = pending · ensure horas pactadas<br/>RentalPeriod::validate() (el retiro sigue en el futuro)
    W->>DB: availableBetween() → si no: ValidationException con el motivo (unavailabilityReason)
    W->>DB: Cliente por RUT normalizado (withTrashed) → restore() si estaba eliminado<br/>o firstOrCreate(), y actualiza la dirección si viene una nueva
    W->>DB: INSERT rentals (status reserved, agreed_daily_rate = tarifa actual, discount 0)
    W->>DB: UPDATE reservation_requests (approved, resolved_by_user_id, resolved_at, resolution_source manual)
    W->>Q: ReservationRequestStatusMail APPROVED (afterCommit)
    W->>DB: COMMIT
    A-->>E: Notificación "Solicitud aceptada y arriendo creado"
```

El rechazo (`RentalWorkflow::reject()`) bloquea la solicitud, exige un motivo, la marca `rejected` y encola el correo REJECTED.

### c) Ciclo de vida del arriendo

```mermaid
stateDiagram-v2
    [*] --> reserved: approve()
    reserved --> active: start() «Registrar entrega»<br/>canStartToday() y sin otro activo<br/>ni devolución dentro de la ventana de limpieza
    reserved --> cancelled: cancelBeforePickup() «Registrar cancelación solicitada»<br/>solo antes del día de retiro, con motivo
    reserved --> cancelled: closeReservation() «Cerrar reserva sin retiro»<br/>solo si isOverdue()
    active --> completed: complete() «Finalizar arriendo» (returned_at = now)
    completed --> [*]
    cancelled --> [*]
    note right of active: displayStatus() muestra «Atrasado»<br/>si se pasó la devolución pactada
```

Correos: `start()` → `RentalStartedMail`; `cancelBeforePickup()` → `RentalCustomerCancellationMail`; `closeReservation()` → `RentalCancelledMail`; `complete()` no envía correo. La restricción `rentals_delivery_status_check` de PostgreSQL impone `delivered_at` y `returned_at` según el estado.

### d) Login del personal y expiración por inactividad

```mermaid
sequenceDiagram
    autonumber
    actor E as Personal
    participant L as /admin/login (App\Filament\Auth\Login)
    participant G as Guard web
    participant AP as AppServiceProvider (listeners)
    participant X as ExpireInactiveSession
    participant JS as session-idle.blade.php

    E->>L: Correo y contraseña ("Recordarme" oculto)
    L->>G: attempt() + canAccessPanel() (activo y rol admin/employee)
    alt Credenciales inválidas
        G->>AP: Event Failed → ActivityRecorder 'login.failed'
    else Correctas
        G->>AP: Event Login → 'login.succeeded'
        L-->>E: Redirect a /admin
    end
    loop Cada petición
        X->>X: ¿≥ 15 min desde auth.last_user_activity? → logout + 401/redirect
        X->>X: Renueva la marca salvo en peticiones Livewire
    end
    JS->>JS: Interacción real (pointer, teclado, scroll, touch) → POST /session/activity<br/>1 s después de la última interacción y cada 30 s durante actividad continua
    JS->>JS: Cada 1 s: si pasó el plazo → POST /session/idle-logout → /admin/login
```

El cierre de sesión dispara `Logout` → `'logout'`. Recuperación de contraseña en [§10](auth.md#recuperación-de-contraseña).

### e) Mantenciones

```mermaid
stateDiagram-v2
    [*] --> scheduled: schedule() «Programar mantención»<br/>(ListMaintenances) · vehículo activo
    [*] --> in_progress: start() «Poner en mantención» (EditVehicle)<br/>vehículo disponible, sin arriendo activo ni reserva vigente
    scheduled --> in_progress: activateDue() (scheduler cada minuto o tras programar)<br/>due_on ≤ hoy, sin otra en curso ni arriendo en conflicto
    scheduled --> cancelled: cancel() «Cancelar mantenimiento»
    in_progress --> completed: complete() «Finalizar mantención»
    completed --> [*]
    cancelled --> [*]
```

`notifyAlerts()` (cada minuto) envía avisos a la campana del personal para mantenciones `in_progress`, `scheduled` vencidas ("pendiente de inicio") o con `due_on` dentro de 3 días ("Próxima"). Envía como máximo uno por usuario, mantención y estado cada 24 h, y lo registra en `maintenance_alert_deliveries`.

## 6.6 Manejo de errores

| Situación | Qué pasa | Dónde |
| --- | --- | --- |
| Validación en una petición Inertia | Redirect back + `errors` en sesión → prop `errors` | Laravel + `HandleInertiaRequests` |
| Validación en un servicio del panel | `ValidationException(['workflow' => …])` → `runWorkflow()` la convierte en una notificación roja | `ReservationRequestResource::runWorkflow()` |
| Validación en un formulario de Filament | Mensajes bajo cada campo (`data.campo`) | Filament |
| Enlace de solicitud alterado | `abort_unless(URL::hasCorrectSignature($request), 403)` | `ReservationRequestController::selectedPeriod()` |
| Enlace de solicitud vencido (> 2 h) | Redirect al catálogo con `notice` | Ídem |
| Retiro ya pasado | `HttpResponseException` → redirect a `/` con `notice` | `abortIfPeriodExpired()` |
| ID mal formado en la ruta | 404 (sin error de cast de PostgreSQL) | `ResolvesPositiveIntegerRouteKeys` |
| Vehículo inactivo sin firma | 404 | `requestRental()` |
| Sin permisos en el panel | 403 (`abort_unless`) o recurso oculto en la navegación | Resources / Policies |
| CSRF 419 en `/solicitud/*` | Redirect a la misma URL con `notice` | `bootstrap/app.php` |
| CSRF 419 / 401 en el panel | El script de inactividad redirige a `/admin/login` | `session-idle.blade.php` |
| Throttle (429) | Página por defecto ("Demasiados intentos. Espera un minuto." en `lang/es.json`) | Laravel |
| 403 / 404 / 500 en visitas Inertia | **No hay páginas de error en React** ni vistas `resources/views/errors/*`. En una visita XHR, el cliente de Inertia muestra en un modal el HTML de error de Laravel (con `APP_DEBUG=false`, la página genérica traducida por `lang/es.json`). En una carga completa se ve esa misma página. | Manejador por defecto de Laravel e Inertia |
| `UniqueConstraintViolationException` de patente | Error de formulario y limpieza de la foto | `VehicleResource::rejectConcurrentLicensePlate()` |
| `UniqueConstraintViolationException` de marca | Reintenta la búsqueda sin distinguir mayúsculas | `Brand::findOrCreateByName()` |
