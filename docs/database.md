# 9. Base de datos (PostgreSQL)

[← Volver al índice](ARCHITECTURE.md)

- **Motor:** PostgreSQL (18.6 en local, 17 en CI). Las migraciones usan `DB::statement` con SQL propio de PostgreSQL, así que **SQLite no está soportado** (comentario en `.env.example`).
- **Conexiones** (`config/database.php`): `pgsql` (por defecto) y `backup_restore` (`RESTORE_DB_*`), usada solo por `db:backup:restore`.
- **Esquema:** `public`. `php artisan db:show` reporta 24 tablas.
- **Zona horaria:** la aplicación trabaja en `UTC` (`config/app.php` → `timezone`). Los `timestamp(0) without time zone` guardan UTC. Las fechas y horas de negocio (`date`, `time`) se interpretan en `America/Santiago` (`config('app.business_timezone')`).

## 9.1 Diagrama entidad-relación

```mermaid
erDiagram
    brands ||--o{ vehicle_models : "brand_id"
    vehicle_categories ||--o{ vehicle_models : "vehicle_category_id"
    vehicle_models ||--o{ vehicle_versions : "vehicle_model_id"
    vehicle_versions ||--o{ vehicles : "vehicle_version_id"
    vehicles ||--o{ reservation_requests : "vehicle_id"
    vehicles ||--o{ rentals : "vehicle_id"
    vehicles ||--o{ maintenances : "vehicle_id"
    customers ||--o{ rentals : "customer_id"
    customers ||--o{ customer_observations : "customer_id"
    customers ||--o{ rental_drivers : "customer_id"
    rentals ||--o{ rental_drivers : "rental_id"
    rentals ||--o{ rental_charges : "rental_id"
    reservation_requests |o--o| rentals : "reservation_request_id (único)"
    users ||--o{ rentals : "created_by_user_id"
    users |o--o{ rentals : "cancelled_by_user_id"
    users |o--o{ reservation_requests : "resolved_by_user_id"
    users ||--o{ maintenances : "user_id"
    users ||--o{ customer_observations : "user_id"
    users ||--o{ rental_charges : "user_id"
    users |o--o{ activity_logs : "actor_id"
    users ||--o{ maintenance_alert_deliveries : "user_id"
    maintenances ||--o{ maintenance_alert_deliveries : "maintenance_id"
    users |o--o{ sessions : "user_id (sin FK)"
    users ||--o{ notifications : "notifiable (morph)"

    users {
        bigint id PK
        varchar name
        varchar last_name "nullable"
        varchar email UK
        timestamp email_verified_at
        varchar password
        varchar role "CHECK admin|employee"
        boolean is_active
        varchar remember_token
    }
    brands {
        bigint id PK
        varchar name UK "y UNIQUE LOWER(TRIM(name))"
    }
    vehicle_categories {
        bigint id PK
        varchar name UK
        text description
    }
    vehicle_models {
        bigint id PK
        bigint brand_id FK
        bigint vehicle_category_id FK
        varchar name "UNIQUE(brand_id, name)"
    }
    vehicle_versions {
        bigint id PK
        bigint vehicle_model_id FK
        varchar name "UNIQUE(vehicle_model_id, name)"
        varchar transmission
        varchar fuel_type
        int passenger_capacity "CHECK > 0"
        int luggage_capacity "nullable, CHECK >= 0"
    }
    vehicles {
        bigint id PK
        bigint vehicle_version_id FK
        smallint year "CHECK >= 1900"
        varchar license_plate UK "y UNIQUE normalizado"
        varchar color "sin UI"
        int odometer_km "sin UI"
        numeric daily_rate "CHECK > 0"
        boolean is_active
        varchar image "ruta en disco public"
    }
    customers {
        bigint id PK
        varchar rut UK
        varchar first_name
        varchar last_name
        varchar email
        varchar phone
        varchar address
        timestamp deleted_at "SoftDeletes"
    }
    customer_observations {
        bigint id PK
        bigint customer_id FK
        bigint user_id FK
        varchar title "nullable"
        text description
    }
    reservation_requests {
        bigint id PK
        bigint vehicle_id FK
        varchar contact_first_name
        varchar contact_last_name
        varchar contact_rut
        varchar contact_email
        varchar contact_phone
        varchar contact_address
        date start_date
        date end_date
        time start_time
        time end_time
        varchar status "CHECK pending|approved|rejected"
        bigint resolved_by_user_id FK
        timestamp resolved_at
        varchar resolution_source "manual|automatic_timeout"
        text rejection_reason
    }
    rentals {
        bigint id PK
        bigint reservation_request_id FK "UNIQUE nullable"
        bigint customer_id FK
        bigint vehicle_id FK
        bigint created_by_user_id FK
        bigint cancelled_by_user_id FK
        date start_date
        date end_date
        time start_time
        time end_time
        numeric agreed_daily_rate "CHECK > 0"
        numeric discount "CHECK >= 0"
        varchar status "CHECK reserved|active|completed|cancelled"
        timestamp delivered_at
        timestamp returned_at
        text cancellation_reason
        timestamp cancelled_at
    }
    rental_drivers {
        bigint rental_id PK, FK
        bigint customer_id PK, FK
    }
    rental_charges {
        bigint id PK
        bigint rental_id FK
        bigint user_id FK
        varchar type
        text description
        numeric amount "CHECK > 0"
        varchar status "CHECK pending|confirmed|cancelled"
    }
    maintenances {
        bigint id PK
        bigint vehicle_id FK
        bigint user_id FK
        varchar title
        text description
        date due_on
        timestamp blocked_from
        timestamp blocked_until
        timestamp started_at
        timestamp completed_at
        int odometer_km "sin uso"
        varchar status "CHECK scheduled|in_progress|completed|cancelled"
    }
    maintenance_alert_deliveries {
        bigint id PK
        bigint maintenance_id FK
        bigint user_id FK
        varchar alert_state "UNIQUE(maintenance_id, user_id, alert_state)"
        timestamp last_sent_at
    }
    activity_logs {
        bigint id PK
        bigint actor_id FK "nullOnDelete"
        bigint actor_id_at_event "trigger"
        varchar action
        varchar subject_type
        bigint subject_id
        json changed_fields
    }
    notifications {
        uuid id PK
        varchar type
        varchar notifiable_type
        bigint notifiable_id
        json data
        timestamp read_at
    }
    sessions {
        varchar id PK
        bigint user_id "index"
        varchar ip_address
        text user_agent
        text payload
        int last_activity "index"
    }
```

Todas las tablas de negocio tienen `created_at`/`updated_at`. Las FK de negocio son `restrictOnDelete()` + `cascadeOnUpdate()`, salvo: `reservation_requests.resolved_by_user_id` y `rentals.reservation_request_id` (`nullOnDelete`), `rental_drivers.rental_id` y `rental_charges.rental_id` (`cascadeOnDelete`), `maintenance_alert_deliveries.*` (`cascadeOnDelete`) y `activity_logs.actor_id` (`nullOnDelete`).

**Tablas de infraestructura de Laravel** (sin relaciones de negocio):

| Tabla | Migración | Uso |
| --- | --- | --- |
| `password_reset_tokens` | `0001_01_01_000000_create_users_table.php` | Tokens del broker de contraseñas (Filament). |
| `sessions` | Ídem + `2026_09_29_031917_add_payload_to_sessions_table.php` | `SESSION_DRIVER=database`; `SessionRevoker` borra por `user_id`. |
| `cache`, `cache_locks` | `0001_01_01_000001_create_cache_table.php` | `CACHE_STORE=database`; locks de `withoutOverlapping()` del scheduler. |
| `jobs`, `job_batches`, `failed_jobs` | `0001_01_01_000002_create_jobs_table.php` | Cola `database` (correos). |
| `notifications` | `2026_10_19_155131_create_notifications_table.php` | Notificaciones de Filament (campana). |
| `migrations` | Laravel | Control de migraciones (29). |

## 9.2 Modelos

### `User` — `app/Models/User.php` → `users`

| Elemento | Detalle |
| --- | --- |
| Atributos asignables | `#[Fillable(['name', 'last_name', 'email', 'password', 'role', 'is_active'])]` |
| Ocultos | `#[Hidden(['password', 'remember_token'])]` |
| Valores por defecto | `$attributes = ['role' => 'employee', 'is_active' => true]` |
| Casts | `email_verified_at` → `datetime`, `password` → `hashed`, `is_active` → `boolean` |
| Traits | `HasFactory`, `Notifiable`, `ResolvesPositiveIntegerRouteKeys` |
| Interfaces | `Filament\Models\Contracts\FilamentUser` (no implementa `MustVerifyEmail`) |
| Métodos | `isAdministrator()`, `canAccessPanel(Panel)` |
| Relaciones | Ninguna declarada (solo `notifications()` de `Notifiable`) |

### `Vehicle` — `app/Models/Vehicle.php` → `vehicles`

| Elemento | Detalle |
| --- | --- |
| `$fillable` | `vehicle_version_id`, `year`, `license_plate`, `color`, `odometer_km`, `daily_rate`, `is_active`, `image` |
| Casts | `year` int, `odometer_km` int, `daily_rate` `decimal:2`, `is_active` bool |
| Mutator | `licensePlate()` → `set: normalizeLicensePlate()` (mayúsculas, sin espacios, `-`, `.` ni `_`) |
| Relaciones | `vehicleVersion()` BelongsTo; `rentals()`, `maintenances()`, `reservationRequests()` HasMany |
| Scopes | `search($term)` (patente, modelo o marca normalizados con `LIKE … ESCAPE '!'`); `availableBetween($start, $end, $startTime)` (ver [§6.5a](flows.md#a-búsqueda-y-solicitud-de-arriendo-sitio-público)); `withOperationalStatus()` (`withExists` → `currently_rented`, `currently_maintained`, `maintenance_pending`) |
| Métodos | `normalizeLicensePlate()` (estático), `operationalStatus()` → Desactivado / En mantención / Arrendado / Mantención pendiente / Disponible (consulta si no se cargó `withOperationalStatus`) |
| Traits | `ResolvesPositiveIntegerRouteKeys` |

### `VehicleVersion` — `vehicle_versions`

`$fillable`: `vehicle_model_id`, `name`, `transmission`, `fuel_type`, `passenger_capacity`, `luggage_capacity`. Casts: capacidades `integer`. Relaciones: `vehicleModel()` BelongsTo, `vehicles()` HasMany. `firstOrCreateForSpecifications(array)` busca por especificaciones y genera `name` como "Transmisión - Combustible - N pasajeros - M maletas".

### `VehicleModel` — `vehicle_models`

`$fillable`: `brand_id`, `vehicle_category_id`, `name`. Relaciones: `brand()`, `vehicleCategory()` BelongsTo; `vehicleVersions()` HasMany.

### `Brand` — `brands`

`$fillable`: `name`. Relación `vehicleModels()` HasMany. `findOrCreateByName($name)`: busca con `LOWER(TRIM(name)) = LOWER(?)` y, si no existe, usa `createOrFirst`. Si choca con el índice único normalizado, reintenta la búsqueda.

### `VehicleCategory` — `vehicle_categories`

`$fillable`: `name`, `description`. Relación `vehicleModels()` HasMany.

### `ReservationRequest` — `reservation_requests`

| Elemento | Detalle |
| --- | --- |
| `$fillable` | `vehicle_id`, `contact_first_name`, `contact_last_name`, `contact_rut`, `contact_email`, `contact_phone`, `contact_address`, `start_date`, `end_date`, `start_time`, `end_time`, `status`, `resolved_by_user_id`, `resolved_at`, `resolution_source`, `rejection_reason` |
| Casts | `start_date`, `end_date` → `date:Y-m-d`; `resolved_at` → `datetime` |
| Relaciones | `vehicle()` BelongsTo. No hay relación declarada para `resolved_by_user_id` ni para el arriendo resultante. |
| Métodos | `estimatedAmount()`: `daily_rate × max(1, días)` |
| Traits | `ResolvesPositiveIntegerRouteKeys` |

### `Rental` — `rentals`

| Elemento | Detalle |
| --- | --- |
| `$fillable` | `reservation_request_id`, `customer_id`, `vehicle_id`, `created_by_user_id`, `cancelled_by_user_id`, `start_date`, `end_date`, `start_time`, `end_time`, `agreed_daily_rate`, `discount`, `status`, `delivered_at`, `returned_at`, `cancellation_reason`, `cancelled_at` |
| Casts | Fechas `date:Y-m-d`; `agreed_daily_rate` `decimal:2`; `delivered_at`, `returned_at`, `cancelled_at` `datetime` |
| Relaciones | `vehicle()`, `customer()` (`withTrashed()`), `cancelledBy()` (User). No hay relaciones para `reservation_request_id` ni `created_by_user_id`. |
| Scopes | `overlappingPeriod($start, $end)`; `overdue()` (reservado no retirado a tiempo o activo con la devolución vencida, en hora de Chile) |
| Métodos | `canStartToday()`, `isOverdue()`, `displayStatus()` (Atrasado / Reservado / Activo / Finalizado / Cancelado) |

### `Customer` — `customers`

`$fillable`: `rut`, `first_name`, `last_name`, `email`, `phone`, `address`. Traits: `SoftDeletes`, `ResolvesPositiveIntegerRouteKeys`. Relaciones: `observations()`, `rentals()` HasMany. Estáticos: `normalizeRut()` (mayúsculas, sin `.`, `-` ni espacios) y `hasValidRutCheckDigit()` (módulo 11; 10 → K, 11 → 0).

### `CustomerObservation` — `customer_observations`

`$fillable`: `customer_id`, `user_id`, `title`, `description`. Relaciones: `customer()` (`withTrashed()`), `user()`.

### `Maintenance` — `maintenances`

`$fillable`: `vehicle_id`, `user_id`, `title`, `description`, `due_on`, `blocked_from`, `blocked_until`, `started_at`, `completed_at`, `status`. Casts: `due_on` `date`; el resto de las marcas, `datetime`. Relación: `vehicle()` (no hay `user()`). Scope `blocking($endDate)`: `in_progress` o `scheduled` con `due_on <= $endDate`. `displayStatus()`: Pendiente / Próxima (≤ 3 días) / Programada / En curso / Realizada / Cancelada.

### `ActivityLog` — `activity_logs`

`$fillable`: `actor_id`, `actor_id_at_event`, `action`, `subject_type`, `subject_id`, `changed_fields`. Cast `changed_fields` → `array`. Relación `actor()` (User). Es polimórfico "a mano": `subject_type` guarda `class_basename()` (por ejemplo `Vehicle`), no la clase completa, y no hay `morphTo`.

### Trait `ResolvesPositiveIntegerRouteKeys`

`app/Models/Concerns/ResolvesPositiveIntegerRouteKeys.php`. Sobrescribe `resolveRouteBindingQuery()`: si el valor no es un entero positivo canónico, agrega `whereRaw('1 = 0')` y produce un 404 en lugar del error `invalid input syntax for type bigint`. Lo usan `User`, `Vehicle`, `Customer` y `ReservationRequest`, que son los modelos con `{record}` o `{vehicle}` en rutas.

## 9.3 Funcionalidades propias de PostgreSQL

| Funcionalidad | ¿Se usa? | Dónde |
| --- | --- | --- |
| Restricciones `CHECK` | **Sí, extensamente** | `users_role_check`; `vehicle_versions_*_capacity_check`; `vehicles_year_check`, `vehicles_daily_rate_check`; `reservation_requests_dates_check`, `_status_check`, `_resolution_check` (coherencia de estado, resolutor y origen), `_rejection_reason_check`; `rentals_dates_check`, `_daily_rate_check`, `_discount_check`, `_status_check`, `_delivery_status_check` (fechas de entrega y devolución según el estado), `_returned_at_check`; `maintenances_blocked_period_check`, `_status_check`, `_completed_check`, `_completed_at_check`; `rental_charges_amount_check`, `_status_check`. |
| Índices únicos de expresión | Sí | `vehicles_license_plate_normalized_unique` sobre `UPPER(REPLACE(... license_plate ...))` y `brands_name_normalized_unique` sobre `LOWER(TRIM(name))` (`2026_11_16_234012_…`). |
| Triggers y funciones PL/pgSQL | Sí | `fill_activity_log_actor_id_at_event()` + trigger `BEFORE INSERT` en `activity_logs` (`2026_11_13_232643_…`). |
| `json` | Sí (no `jsonb`) | `activity_logs.changed_fields`, `notifications.data`. `VehicleMaintenance::notifyAlerts()` consulta `data->viewData->maintenance_id` sin índice. |
| Bloqueos de fila (`SELECT … FOR UPDATE`) | Sí | `lockForUpdate()` en `RentalWorkflow`, `VehicleMaintenance`, `EmployeeManagement` y `ReservationRequestController`. |
| UUID | Solo `notifications.id` | — |
| PK compuesta | `rental_drivers (rental_id, customer_id)` | — |
| Funciones de sistema | `current_database()`, `inet_server_addr()`, `inet_server_port()`, `pg_class`/`pg_namespace`, `information_schema.tables` | `DatabaseBackup` (comprobar que la base de restauración sea distinta y esté vacía, y contar filas). |
| Herramientas `pg_dump` / `pg_restore` | Sí | `DatabaseBackup` (formato *custom*, `--single-transaction`, `--no-owner`). |
| Enums nativos, arrays, GIN, búsqueda full-text, índices parciales, schemas adicionales | **No** | Los estados son `varchar` + `CHECK`; la búsqueda usa `LIKE` sobre expresiones. |

## 9.4 Migraciones relevantes

| Migración | Qué hace |
| --- | --- |
| `0001_01_01_000000_create_users_table.php` | `users` con `last_name`, `role` (`CHECK`), `is_active`; `password_reset_tokens`; `sessions`. |
| `2026_09_29_030050` … `030123` | Catálogo `brands` → `vehicle_categories` → `vehicle_models` → `vehicle_versions` → `vehicles`, con `CHECK`. |
| `2026_09_29_030131_create_customers_table.php` | `customers` con `rut` único. |
| `2026_09_29_030139_create_reservation_requests_table.php` | Solicitudes y sus 4 `CHECK`. |
| `2026_09_29_030147_create_rentals_table.php` | Arriendos y sus 6 `CHECK`. |
| `2026_09_29_030155_create_rental_drivers_table.php`, `…030223_create_rental_charges_table.php` | Conductores adicionales y cargos. **Sin modelo ni uso** (ver [§15](technical-notes.md)). |
| `2026_09_29_030206_create_maintenances_table.php` | Mantenciones y sus `CHECK`. |
| `2026_09_29_030215_create_customer_observations_table.php` | Observaciones. |
| `2026_09_29_162730_add_image_to_vehicles_table.php` | Columna `image`. `…171244_add_image_column_to_vehicles_table.php` es un no-op que se conserva por historial. |
| `2026_10_01_120000_add_deleted_at_to_customers_table.php` | `SoftDeletes` en clientes. |
| `2026_10_01_130000_add_contact_address_to_reservation_requests_table.php` | Dirección opcional. |
| `2026_10_19_155131_create_notifications_table.php` | Notificaciones de base de datos. |
| `2026_10_19_181212_add_resolution_source_to_reservation_requests_table.php` | `resolution_source` (`manual` / `automatic_timeout`) y redefinición de `reservation_requests_resolution_check`. La expiración automática se retiró después (commit `0b0d88c`). |
| `2026_10_21_212254_create_activity_logs_table.php` | Auditoría, índice `(created_at, id)`. |
| `2026_10_29_214025_add_agreed_times_to_reservations_and_rentals.php` | `start_time`/`end_time` en solicitudes y arriendos (nullables: los registros antiguos no tienen hora). |
| `2026_11_09_011634_create_maintenance_alert_deliveries_table.php` | Control de frecuencia de avisos. |
| `2026_11_09_171726_add_cancellation_details_to_rentals_table.php` | Motivo, autor y fecha de cancelación. |
| `2026_11_13_212250_invalidate_pending_password_reset_tokens.php` | Borra los tokens pendientes al cambiar el flujo de recuperación. |
| `2026_11_13_232643_add_actor_id_at_event_to_activity_logs_table.php` | `actor_id_at_event` + backfill + trigger. |
| `2026_11_16_234012_add_normalized_unique_indexes_to_vehicles_and_brands.php` | Índices únicos normalizados. |

## 9.5 Seeders y factories

| Archivo | Contenido |
| --- | --- |
| `database/seeders/DatabaseSeeder.php` | Vacío a propósito ("Production data is provisioned explicitly; tests use factories"). |
| `database/seeders/UsabilityTestSeeder.php` | Crea 2 vehículos (Toyota Corolla Cross SUV y Fiat 500 Citycar), 1 cliente y 3 arriendos `completed` del mes anterior para las pruebas de usabilidad del reporte. Solo corre en `local` con la base `rentacar_usabilidad` o en `testing` con una base `rentacar_testing_<32 hex>`. Exige que no haya vehículos y que exista al menos un usuario activo. |
| `database/seeders/DevelopmentSeeder.php` | **Local, no versionado** (`.gitignore`). |
| `database/factories/UserFactory.php` | Única factory: `name`, `email` único, `email_verified_at`, `password` = `password` hasheado, `remember_token`; estado `unverified()`. No tiene estados de rol: las pruebas fijan `role` a mano. |

Las demás entidades de prueba se crean con `Model::create()` dentro de los tests.
