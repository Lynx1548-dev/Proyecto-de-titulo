# 11. Procesos en segundo plano

[← Volver al índice](ARCHITECTURE.md)

## 11.1 Colas

| Aspecto | Valor |
| --- | --- |
| Driver | `database` (`QUEUE_CONNECTION=database`; `config/queue.php` sin cambios: cola `default`, `retry_after` 90 s, `after_commit` `false`) |
| Tablas | `jobs`, `job_batches`, `failed_jobs` |
| Worker en desarrollo | `php artisan queue:listen --tries=1 --timeout=0` (proceso `queue` de `php artisan dev`) |
| Worker en producción | No hay configuración versionada (Supervisor, systemd, etc.). `DEPLOYMENT.md` (local) sugiere `php artisan queue:work database --queue=default --tries=3 --timeout=60`. ⚠️ Por confirmar en el entorno real. |
| Horizon | No instalado |
| Pruebas | `QUEUE_CONNECTION=sync` en `phpunit.xml` |

**No hay clases Job** (`app/Jobs` no existe). Lo que se encola es:

| Elemento encolado | Clase | Quién lo lanza | Reintentos |
| --- | --- | --- | --- |
| Correo de solicitud recibida, aprobada o rechazada | `App\Mail\ReservationRequestStatusMail` | `ReservationRequestController::store()`, `RentalWorkflow::approve()` / `reject()` | `$tries = 3`, `$backoff = [30, 120, 300]` |
| Correo de entrega registrada | `App\Mail\RentalStartedMail` | `RentalWorkflow::start()` | Ídem |
| Correo de cancelación a pedido del cliente | `App\Mail\RentalCustomerCancellationMail` | `RentalWorkflow::cancelBeforePickup()` | Ídem |
| Correo de reserva cerrada sin retiro | `App\Mail\RentalCancelledMail` | `RentalWorkflow::closeReservation()` | Ídem |
| Enlace de recuperación de contraseña | `Filament\Auth\Notifications\ResetPassword` (`ShouldQueue`) | `App\Filament\Auth\RequestPasswordReset` | Por defecto |

Todos los Mailables implementan `ShouldQueue`, usan `SerializesModels` y llaman a `$this->afterCommit()` en el constructor: se envían **solo si la transacción del servicio se confirma**. Se despachan con `Mail::to(...)->queue(...)`.

## 11.2 Eventos, listeners, observers, notificaciones y correo

### Eventos → listeners (`php artisan event:list`)

| Evento | Listener | Archivo | Efecto |
| --- | --- | --- | --- |
| `Illuminate\Auth\Events\Login` | Closure | `app/Providers/AppServiceProvider.php:49` | `ActivityRecorder::record('login.succeeded', …)` |
| `Illuminate\Auth\Events\Failed` | Closure | `AppServiceProvider.php:54` | `record('login.failed', …)` |
| `Illuminate\Auth\Events\Logout` | Closure | `AppServiceProvider.php:57` | `record('logout', …)` |
| `Illuminate\Auth\Events\PasswordReset` | Closure | `AppServiceProvider.php:63` | `SessionRevoker::revoke($user)` |
| `Illuminate\Auth\Events\Registered` | `SendEmailVerificationNotification` | Laravel (automático) | Ningún flujo dispara `Registered`. |
| `eloquent.created/updated/deleted/restored: App\Models\*` (11 modelos) | `App\Observers\ActivityObserver` | `AppServiceProvider::boot()` | Registro en `activity_logs`. |

No hay clases en `app/Events` ni `app/Listeners`.

### Observer

`app/Observers/ActivityObserver.php` registra un evento por operación sobre `User`, `Customer`, `CustomerObservation`, `Vehicle`, `ReservationRequest`, `Rental`, `Maintenance`, `Brand`, `VehicleCategory`, `VehicleModel` y `VehicleVersion`. En `updated` ignora `created_at`, `updated_at`, `remember_token` y `deleted_at`, y no registra nada si no queda ningún campo. `ActivityRecorder` escribe con la conexión del modelo observado (`ActivityLog::on($subject?->getConnectionName())`), así que la auditoría queda en la misma transacción.

Los cambios hechos con el Query Builder (por ejemplo `DB::table('maintenance_alert_deliveries')`) no pasan por el observer.

### Notificaciones

| Notificación | Canal | Envío | Destinatarios | Origen |
| --- | --- | --- | --- | --- |
| "Nueva solicitud de arriendo" (con acción "Ver solicitud") | Base de datos (campana de Filament) | `NotificationFacade::sendNow()` (**síncrono**, dentro de la transacción) | Todo el personal activo | `ReservationRequestController::store()` |
| "Mantención en curso", "Mantención pendiente de inicio", "Próxima mantención" | Base de datos | `sendNow()` | Personal activo; máximo 1 cada 24 h por usuario, mantención y estado | `VehicleMaintenance::notifyAlerts()` |
| Recuperación de contraseña | Correo | Cola | Usuario | `RequestPasswordReset` |
| Verificación de correo (Breeze) | Correo | Síncrono | Usuario | `EmailVerificationNotificationController` (sin uso en la interfaz) |

No hay clases en `app/Notifications`. Las notificaciones de la campana se construyen con `Filament\Notifications\Notification::make()->…->toDatabase()`. El panel **no hace polling** (`databaseNotificationsPolling(null)`).

### Correo

- Mailables con plantillas Markdown en `resources/views/emails/*.blade.php`. Los textos del usuario (nombre, motivo) se escapan con `EscapesMarkdown::escapeMarkdown()` y se imprimen con `{!! !!}`.
- `MAIL_MAILER=log` por defecto: los correos se escriben en el log y no se entregan.
- Remitente: `MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME`.

## 11.3 Tareas programadas y comandos Artisan propios

Definidos en `routes/console.php` (no existe `app/Console/Kernel.php`):

| Comando | Programación | Opciones del scheduler | Servicio | Qué hace |
| --- | --- | --- | --- | --- |
| `maintenances:activate-due` | `everyMinute()` | `withoutOverlapping()` | `VehicleMaintenance::activateDue()` | Pasa a `in_progress` las mantenciones `scheduled` con `due_on <= hoy` (hora de Chile) si el vehículo está activo, no tiene otra en curso y no tiene un arriendo activo, una reserva atrasada o una reserva que termine en o después de la fecha programada. Imprime "Mantenciones iniciadas: N". |
| `maintenances:notify-alerts` | `everyMinute()` | `withoutOverlapping()` | `VehicleMaintenance::notifyAlerts()` | Avisos a la campana (ver arriba), con deduplicación en `maintenance_alert_deliveries`. |
| `db:backup --if-due` | `hourly()` | `runInBackground()` | `DatabaseBackup::create(true)` | Respaldo con `pg_dump --format=custom` si el último tiene ≥ 22 h. Lo verifica con `pg_restore --list`, lo publica como `rentacar-YYYYMMDDTHHMMSSuuuuuuZ.dump` (permisos `0600`, directorio `0700`) y usa un `flock` para no correr dos a la vez. |
| `db:backup:list` | Manual | — | `DatabaseBackup::versions()` / `isOverdue()` | Lista los respaldos; termina con código 1 si el último tiene más de 24 h. |
| `db:backup:restore {version}` | Manual | — | `DatabaseBackup::restore()` | Restaura en la conexión `backup_restore` (debe ser **otra** base y estar **vacía**) con `--single-transaction --exit-on-error --no-owner --no-privileges` y compara los conteos por tabla con la base actual. |
| `inspire` | Manual | — | — | Comando de ejemplo de Laravel. |

`VehicleMaintenance::schedule()` también llama a `activateDue()` con `DB::afterCommit()` al programar una mantención, para que una con fecha de hoy se active sin esperar al scheduler.

**Ejecución:** en desarrollo, `php artisan schedule:work`. En producción hace falta un cron `* * * * * php artisan schedule:run`; no está versionado. ⚠️ Por confirmar en el entorno real. `withoutOverlapping()` usa los locks de caché (`cache_locks`, porque `CACHE_STORE=database`).

## 11.4 Broadcasting / websockets

**No se usan.** `BROADCAST_CONNECTION=log` en `.env.example`, no existe `routes/channels.php`, no hay eventos `ShouldBroadcast` ni Reverb/Pusher/Echo en `package.json`. La campana de Filament tampoco usa websockets.
