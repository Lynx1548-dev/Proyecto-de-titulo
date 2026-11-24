# 8. Panel de administración (Filament)

[← Volver al índice](ARCHITECTURE.md)

Filament 5.9.0 sobre Livewire 4.4.8. Las rutas, recursos, páginas y widgets están en [§5c](routes.md#c-panel-filament). Esta sección explica cómo está configurado y construido el panel.

## 8.1 Configuración del panel

Archivo: `app/Providers/Filament/AdminPanelProvider.php`.

| Opción | Valor | Efecto |
| --- | --- | --- |
| `->default()->id('admin')->path('admin')` | Panel único | Todo cuelga de `/admin`. |
| `->login(Login::class)` | `app/Filament/Auth/Login.php` | Login sin "Recordarme". |
| `->passwordReset(RequestPasswordReset::class, ResetPassword::class)` | `app/Filament/Auth/*` | Recuperación de contraseña endurecida (ver [§10](auth.md#recuperación-de-contraseña)). |
| `->profile(EditProfile::class)` | `app/Filament/Auth/EditProfile.php` | Perfil propio (nombre, correo, contraseña). |
| `->databaseNotifications()` + `->databaseNotificationsPolling(null)` | Campana de notificaciones **sin polling** | Las notificaciones (tabla `notifications`) se cargan al abrir una página, no en segundo plano, para no renovar la sesión. |
| `->globalSearch(false)` | Búsqueda global desactivada | `VehicleResource` define atributos de búsqueda global que nunca se usan (ver [§15](technical-notes.md)). |
| `->brandname('Rentacar')` | Marca | — |
| `->homeUrl(fn () => route('home'))` | Logo → sitio público | — |
| `->colors(['primary' => Color::Blue])` | Color primario | Sin tema Vite propio (`viteTheme` no se usa). |
| `->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.session-idle'))` | Script de inactividad | `resources/views/filament/session-idle.blade.php`. |
| `->discoverResources/Pages/Widgets(...)` | Autodescubrimiento en `app/Filament/{Resources,Pages,Widgets}` | Los widgets de reportes se excluyen con `$isDiscovered = false`. |
| `->pages([Dashboard::class])`, `->widgets([AccountWidget::class])` | Dashboard mínimo | — |
| `->middleware([...])`, `->authMiddleware([...])` | Ver [§4.2](request-lifecycle.md#panel-filament-admin) | — |

**No se usan:** tenancy, plugins de terceros, clusters, grupos de navegación, modo SPA, registro, verificación de correo ni MFA del panel.

### Navegación

Todos los ítems están en el primer nivel:

| Ítem | Clase | Icono | `navigationSort` | Visible para |
| --- | --- | --- | --- | --- |
| Escritorio | `Filament\Pages\Dashboard` | (Filament) | (Filament) | Personal |
| Solicitudes de arriendo | `ReservationRequestResource` | `OutlinedClipboardDocumentList` | `-2` | Personal |
| Gestión de arriendos | `RentalResource` | `OutlinedKey` | — | Personal |
| Gestionar vehículos | `VehicleResource` | `OutlinedTruck` | — | Personal |
| Mantenimiento | `MaintenanceResource` | `OutlinedWrenchScrewdriver` | — | Personal |
| Gestionar clientes | `CustomerResource` | `OutlinedUsers` | — | Personal (`CustomerPolicy::viewAny`) |
| Gestionar empleados | `EmployeeResource` | `OutlinedUserGroup` | — | Administrador |
| Reportes estadísticos | `StatisticalReports` | `OutlinedChartBar` | — | Personal |
| Registro de actividad | `ActivityLogResource` | `OutlinedClipboardDocumentList` | `99` | Administrador |

El orden de los ítems sin `navigationSort` depende del criterio por defecto de Filament. ⚠️ Por confirmar visualmente.

## 8.2 Cómo están construidos los formularios

| Formulario | Ubicación | Particularidades |
| --- | --- | --- |
| Vehículo | `app/Filament/Resources/Vehicles/Schemas/VehicleForm.php` | 4 `Section`: identificación, imagen, características, tarifa y estado. Los campos `brand`, `model`, `category`, `transmission`, `fuel_type`, `passenger_capacity`, `luggage_capacity` e `is_disabled` son **virtuales**: no son columnas de `vehicles` y las páginas los traducen a `vehicle_version_id` e `is_active`. La patente se normaliza con `mutateStateForValidationUsing` y se valida con `scopedUnique` sobre la misma expresión del índice `vehicles_license_plate_normalized_unique`. La foto usa `FileUpload` (jpeg, png o webp; ≤ 5 MB; disco `public`, directorio `vehicles`; `preventFilePathTampering()`; editor de imagen; obligatoria al crear). Las opciones de categoría combinan las existentes con una lista fija (Sedán, SUV, Hatchback, Pickup, Van). |
| Cliente | `CustomerResource::form()` | RUT con regex, `dehydrateStateUsing(Customer::normalizeRut)` y una regla closure: dígito verificador módulo 11 (solo si el RUT cambió) y unicidad normalizada que incluye clientes eliminados. El correo se guarda en minúsculas. |
| Empleado | `EmployeeResource::form()` | Correo único en minúsculas, contraseña ≥ 8 con confirmación, obligatoria solo al crear y guardada solo si se rellena (`dehydrated(fn ($state) => filled($state))`). |
| Observación | `ObservationsRelationManager::form()` | `title` (≤ 150) y `description` (≤ 10000). `user_id` se inyecta en `mutateDataUsing`. |
| Modales de acción | En cada Resource | Motivo de rechazo o cancelación (`Textarea`, obligatorio, ≤ 2000), puesta en mantención (`title`, `description`, `end_date` estimada) y programación (`vehicle_id` buscable con vehículos activos, `title`, `description`, `due_on` ≥ hoy). |

Hooks del ciclo de vida usados:

| Página | Hook | Uso |
| --- | --- | --- |
| `CreateVehicle` | `mutateFormDataBeforeCreate`, `handleRecordCreation` | Resolver marca → categoría → modelo → versión; convertir la violación concurrente de patente única en un error de formulario. `$hasDatabaseTransactions = true`. |
| `EditVehicle` | `mutateFormDataBeforeFill`, `mutateFormDataBeforeSave`, `handleRecordUpdate` | Lo mismo al editar; restaura los atributos sin `refresh()` porque la transacción de PostgreSQL quedó abortada. |
| `CreateEmployee` | `mutateFormDataBeforeCreate` | Fuerza `role = 'employee'` e `is_active = true`; `abort_unless(canCreate(), 403)`. |
| `EditEmployee` | `mutateFormDataBeforeFill`, `mutateFormDataBeforeSave` | Quita `password` al llenar; descarta `role`, `is_active` y `password_confirmation` al guardar; `abort_unless(canEdit(), 403)`. |
| `EditProfile` | `handleRecordUpdate` | Anula `email_verified_at` si cambia el correo. |

## 8.3 Cómo están construidas las tablas

- **Una página por estado:** cada recurso de flujo separa "actual" e "historial" con `modifyQueryUsing` en dos páginas `ListRecords` que comparten `table()`. Por ejemplo, `ListRentals` filtra `reserved`/`active` y `RentalHistory` filtra `completed`/`cancelled`.
- **Búsqueda personalizada en SQL:** `searchable(query: …)` con `whereRaw(... LIKE ? ESCAPE '!')` y escapado manual de `!`, `%` y `_`. Normaliza RUT (`UPPER(REPLACE(...))`) y patentes (`Vehicle::scopeSearch`). En clientes concatena columnas (`first_name || ' ' || last_name || …`).
- **Estados:** `badge()` + `formatStateUsing()` + `color()`. En arriendos y mantenciones el texto viene de `Rental::displayStatus()` / `Maintenance::displayStatus()`, que calculan "Atrasado", "Próxima", "Pendiente", etc.
- **Fechas:** `dateTime('d/m/Y H:i')->timezone(config('app.business_timezone'))` para mostrar en hora de Chile lo que se guarda en UTC.
- **Montos:** `money('CLP')`. `ReservationRequest::estimatedAmount()` se calcula al vuelo en una columna `state()`.
- **Vacíos:** `emptyStateHeading` en español en todas las tablas.
- **Lista de vehículos:** no es una tabla. `ListVehicles` extiende `Filament\Resources\Pages\Page` con `WithPagination`, `#[Url] public string $search` y la vista `resources/views/filament/resources/vehicles/pages/list-vehicles.blade.php` (grilla de tarjetas de 9 por página con estado operativo y enlace a editar).
- **Reportes:** `StatisticalReports` usa Blade propio con tablas HTML y dos `ChartWidget` que reciben `rows` como propiedad `#[Locked]`.

**Acciones masivas, exportaciones e importaciones:** no hay. `canDeleteAny()` devuelve `false` en todos los recursos y `ActivityLogResource` deja vacías las `toolbarActions`. No hay `Exporter` ni `Importer`.

<a id="acciones-y-flujos"></a>
## 8.4 Acciones y flujos

Todas las acciones de negocio siguen el mismo esquema:

```php
Action::make('approve')->requiresConfirmation()
    ->visible(fn (ReservationRequest $record) => $record->status === 'pending')   // solo para la UI
    ->action(fn ($record) => ReservationRequestResource::runWorkflow(
        fn () => app(RentalWorkflow::class)->approve($record, auth()->id()),
        'Solicitud aceptada y arriendo creado',
    ));
```

`ReservationRequestResource::runWorkflow()` ejecuta la operación, muestra una notificación de éxito o convierte la `ValidationException` del servicio en una notificación de error. La regla real vive en el servicio, que vuelve a bloquear y comprobar el estado. `visible()` solo oculta botones.

| Acción | Dónde | Servicio |
| --- | --- | --- |
| Aceptar / Rechazar solicitud | Tabla y vista de solicitud | `RentalWorkflow::approve` / `reject` |
| Registrar entrega | Tabla de arriendos | `RentalWorkflow::start` |
| Finalizar arriendo | Ídem | `RentalWorkflow::complete` |
| Registrar cancelación solicitada | Ídem | `RentalWorkflow::cancelBeforePickup` |
| Cerrar reserva sin retiro | Ídem | `RentalWorkflow::closeReservation` |
| Poner en mantención / Finalizar mantención | Cabecera de `EditVehicle` | `VehicleMaintenance::start` / `complete` |
| Programar mantención | Cabecera de `ListMaintenances` | `VehicleMaintenance::schedule` |
| Finalizar / Cancelar mantenimiento | Tabla de mantenciones | `VehicleMaintenance::complete` / `cancel` |
| Desvincular empleado | Tabla y edición de empleados | `EmployeeManagement::unlink` |
| Eliminar cliente | Tabla y edición de clientes | `DeleteAction` de Filament (borrado lógico) |

La acción "Registrar entrega" usa un `visible()` especial: sigue visible si su modal ya estaba abierto (`$livewire->mountedActions`), para que una confirmación tardía llegue al servicio y muestre por qué se rechaza.

## 8.5 Lógica exclusiva de Filament y lógica reutilizada

**Solo en Filament:**

- Resolución y creación del catálogo marca → categoría → modelo → versión (`CreateVehicle`/`EditVehicle`, duplicada en ambas páginas).
- Manejo de la carrera por patente única y limpieza de la foto (`VehicleResource::rejectConcurrentLicensePlate`).
- Validación de RUT único al editar clientes y alta de observaciones con `user_id`.
- Alta y edición de empleados (forzado de rol y estado).
- SQL de búsqueda de cada tabla y las condiciones de visibilidad de las acciones. Estas repiten las precondiciones de los servicios; por ejemplo, `cancelBeforePickup` compara `start_date` con hoy en la acción y en el servicio.

**Reutilizada desde el resto de la aplicación:**

- Servicios `RentalWorkflow`, `VehicleMaintenance`, `EmployeeManagement` y `MonthlyRentalReport`.
- Scopes y estados de los modelos (`withOperationalStatus`, `search`, `displayStatus`, `isOverdue`, `canStartToday`).
- `Customer::normalizeRut()` y `Customer::hasValidRutCheckDigit()`, compartidos con el formulario público.
- `RentalPeriod::validate()`, a través de `RentalWorkflow::approve()`.

**Acoplamiento inverso (el resto de la aplicación depende de Filament):** `ReservationRequestController::store()` y `VehicleMaintenance::notifyAlerts()` construyen `Filament\Notifications\Notification` y usan `ReservationRequestResource::getUrl()` / `MaintenanceResource::getUrl()`. Además, `VehicleMaintenanceActions`, `RentalResource` y `MaintenanceResource` llaman a `ReservationRequestResource::runWorkflow()` (ver [§15](technical-notes.md)).
