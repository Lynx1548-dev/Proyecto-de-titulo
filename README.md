# Rentacar

<p align="center">
  Gestión de arriendos de vehículos: catálogo público, solicitudes y operación interna en una misma aplicación.
</p>

<p align="center">
  <a href="https://laravel.com"><img src="https://cdn.simpleicons.org/laravel/000/fff" alt="Laravel" width="28" height="28"></a>
  &nbsp;
  <a href="https://react.dev"><img src="https://cdn.simpleicons.org/react/000/fff" alt="React" width="28" height="28"></a>
  &nbsp;
  <a href="https://www.postgresql.org"><img src="https://cdn.simpleicons.org/postgresql/000/fff" alt="PostgreSQL" width="28" height="28"></a>
  &nbsp;
  <a href="https://tailwindcss.com"><img src="https://cdn.simpleicons.org/tailwindcss/000/fff" alt="Tailwind CSS" width="28" height="28"></a>
</p>

<p align="center">
  <a href="#instalación">Instalación</a> ·
  <a href="#uso-rápido">Uso rápido</a> ·
  <a href="#configuración">Configuración</a> ·
  <a href="#desarrollo-y-pruebas">Pruebas</a> ·
  <a href="https://github.com/Lynx1548-dev/Proyecto-de-titulo/actions/workflows/laravel-ci.yml">CI</a>
</p>

## Qué resuelve

Rentacar permite consultar disponibilidad por fecha y hora, enviar una solicitud de arriendo y gestionar su revisión desde un panel para el personal. Una solicitud **no confirma una reserva**: la aprobación del equipo crea el arriendo reservado, que luego puede entregarse y finalizarse.

Es una aplicación académica de gestión, no una pasarela de pagos. El repositorio es privado y requiere autorización para clonarlo; no hay paquetes publicados en npm, Homebrew ni releases de instalación.

```text
Catálogo → Solicitud → Revisión del personal → Reserva → Entrega → Devolución
                             └→ Rechazo
```

### Funcionalidades

- **Catálogo público:** búsqueda por período, tipo de vehículo, transmisión y precio diario.
- **Solicitudes y arriendos:** revisión, aprobación, rechazo, entrega, devolución y cancelación anticipada de reservas a petición del cliente.
- **Flota y mantenciones:** vehículos, imágenes, programación de mantenciones y avisos para el personal.
- **Clientes y personal:** fichas de clientes, observaciones y acceso diferenciado para administradores y empleados.
- **Seguimiento:** historial de actividad y reportes mensuales de arriendos por vehículo y categoría.
- **Operación:** correos en cola, expiración de sesión por inactividad y respaldos PostgreSQL con ensayo de restauración en una base aislada.

### Arquitectura

| Capa | Tecnología |
| --- | --- |
| Aplicación y reglas de negocio | Laravel 13 / PHP |
| Catálogo y formularios públicos | Inertia 2 / React 18 |
| Panel del personal | Filament 5 / Livewire |
| Base de datos | PostgreSQL |
| Estilos y compilación | Tailwind CSS 4 / Vite 8 |
| Pruebas | PHPUnit 12 / Node.js Test Runner / Vitest 5 |

Las versiones exactas se fijan en [`composer.lock`](composer.lock) y [`package-lock.json`](package-lock.json). No es necesario instalar React ni Laravel globalmente.

## Instalación

### Requisitos

- Git y acceso autorizado al repositorio en GitHub.
- **PHP 8.5**, la versión utilizada en CI, y Composer 2. Instala las extensiones requeridas por Composer, además de `pdo_pgsql`, `intl` y GD con soporte WebP para las imágenes.
- **Node.js 22.22.2 o posterior de la rama 22**, con npm. Este rango satisface los requisitos de las herramientas fijadas en el lockfile; CI utiliza Node.js 22.
- **PostgreSQL**, con una base vacía y credenciales con permisos para ejecutar las migraciones. CI utiliza PostgreSQL 17. Las migraciones del proyecto no son compatibles con SQLite.
- Para respaldos: `pg_dump` y `pg_restore` compatibles con el servidor PostgreSQL.

### Desde el código fuente

Los comandos siguientes usan una terminal compatible con Bash. La autenticación de Git debe estar configurada antes de clonar el repositorio privado.

```bash
git clone https://github.com/Lynx1548-dev/Proyecto-de-titulo.git
cd Proyecto-de-titulo
cp .env.example .env
composer install --no-interaction
npm ci --ignore-scripts
```

Edita `.env` antes de continuar:

- Establece `APP_NAME=Rentacar` y `APP_LOCALE=es`.
- Configura `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD` para tu base local. El nombre sugerido en la plantilla es `rentacar_local`; las migraciones no crean la base de datos.
- Ajusta `APP_URL` a la dirección desde la que accederás a la aplicación.
- Conserva `MAIL_MAILER=log` para desarrollo sin entrega de correo real.

Después prepara la aplicación:

```bash
composer check-platform-reqs
php artisan key:generate --no-interaction
php artisan migrate --no-interaction
php artisan storage:link --no-interaction
npm run build
```

`storage:link` publica las imágenes guardadas en `storage/app/public`. El directorio raíz del servidor web debe ser `public/`, nunca la raíz del repositorio.

> No ejecutes estos pasos sobre una base de producción existente como si fuera una instalación nueva. No subas `.env`, credenciales ni respaldos a Git.

### Primera cuenta del personal

No hay registro público de cuentas ni credenciales predeterminadas. Crea la primera cuenta mediante el asistente de Filament:

```bash
php artisan make:filament-user --panel=admin
```

Introduce la contraseña en el asistente, no mediante una opción de terminal que quede en el historial. El modelo asigna inicialmente el rol `employee`.

**Solo en una instalación nueva con una única cuenta**, puedes convertir esa cuenta en administrador:

```bash
php artisan tinker --execute 'App\Models\User::sole()->update(["role" => "admin"]);'
```

`sole()` exige que exista exactamente una cuenta; si ya hay varias, detente e identifica explícitamente la cuenta que debe recibir permisos. No conviertas en administradores a todos los usuarios. El seeder predeterminado no carga datos.

## Uso rápido

```bash
composer run dev
```

Este comando inicia el servidor local, Vite, el listener de la cola y los logs. Abre la dirección que muestre Artisan.

| Ruta | Uso |
| --- | --- |
| `/` | Seleccionar fechas y horas de retiro y devolución. |
| `/vehiculos` | Consultar vehículos disponibles y aplicar filtros. |
| `/ayuda` | Revisar horarios y el proceso de solicitud. |
| `/admin/login` | Ingresar como personal autorizado. |
| `/admin` | Acceder al panel de gestión. |

Para probar el flujo completo, entra al panel, carga la flota y luego envía una solicitud desde el catálogo público. La disponibilidad se vuelve a comprobar al aprobar la solicitud y al entregar el vehículo.

El scheduler **no forma parte de `composer run dev`**. Si necesitas activar mantenciones y avisos programados, ejecútalo en otra terminal, una vez configurados los respaldos:

```bash
php artisan schedule:work --no-interaction
```

El scheduler también intenta crear respaldos; necesita los binarios PostgreSQL y un directorio privado escribible.

## Configuración

La aplicación se configura con variables de entorno, no con un manifiesto propio. La referencia inicial es [`.env.example`](.env.example); las opciones se resuelven en [`config/`](config).

| Variables / archivo | Propósito |
| --- | --- |
| `APP_NAME`, `APP_URL`, `APP_LOCALE` | Nombre, URL base e idioma. |
| `APP_KEY` | Clave de cifrado generada durante la instalación; debe mantenerse estable. |
| `DB_*` | Conexión PostgreSQL de la aplicación. |
| `SESSION_DRIVER=database`, `SESSION_LIFETIME=15` | Sesiones persistidas y límite de inactividad del panel. |
| `QUEUE_CONNECTION=database` | Cola de correos; necesita un worker o listener activo. |
| `MAIL_MAILER`, `MAIL_*` | Transporte, credenciales y remitente de correo. Con `log`, los mensajes se escriben en los logs y no se entregan. |
| `config/app.php` | Almacenamiento temporal en UTC y zona horaria de negocio `America/Santiago`. |
| `BACKUP_PATH`, `BACKUP_PG_BIN` | Directorio privado de respaldos y ubicación opcional de los binarios PostgreSQL. |
| `RESTORE_DB_HOST`, `RESTORE_DB_PORT`, `RESTORE_DB_DATABASE`, `RESTORE_DB_USERNAME`, `RESTORE_DB_PASSWORD` | Conexión independiente para ensayos de restauración. |

Las opciones de respaldo y restauración se definen en [`config/database.php`](config/database.php); añádelas a tu `.env` si no aparecen en la plantilla de la revisión que clonaste. Sin `BACKUP_PATH`, se usa `storage/app/private/database-backups`. Nunca apuntes ese directorio a `public/`.

Para entregar correos reales, configura el transporte y el remitente en `.env` y mantén la cola en ejecución. Las plantillas de los mensajes están en [`resources/views/emails/`](resources/views/emails).

### Comandos operativos

| Comando | Efecto |
| --- | --- |
| `php artisan queue:work` | Procesa la cola, incluidos los correos pendientes. |
| `php artisan schedule:list` | Muestra las tareas programadas. |
| `php artisan maintenances:activate-due` | Inicia las mantenciones cuya fecha ha llegado. |
| `php artisan maintenances:notify-alerts` | Genera avisos de mantenciones para el personal. |
| `php artisan db:backup` | Crea un respaldo privado en formato PostgreSQL custom. |
| `php artisan db:backup:list` | Lista respaldos y termina con error si no hay uno de las últimas 24 horas. |

`db:backup:restore` recibe como argumento un nombre exacto mostrado por `db:backup:list`. **Escribe en la base indicada por `RESTORE_DB_*`**, que debe estar vacía y ser distinta de la base de la aplicación. El comando compara los conteos restaurados con los del origen actual; un respaldo anterior puede diferir si el origen cambió después de crearlo.

Las tareas se declaran en [`routes/console.php`](routes/console.php): activación y avisos de mantenciones cada minuto, y comprobación de respaldo cada hora. El respaldo programado se crea si el último tiene al menos 22 horas. En producción, el scheduler y la cola requieren procesos supervisados; `artisan serve` es solo para desarrollo. Usa `APP_ENV=production`, `APP_DEBUG=false` y HTTPS al desplegar.

## Desarrollo y pruebas

### Estructura

```text
app/                Recursos Filament, HTTP, modelos y servicios de negocio
config/             Configuración de aplicación y servicios
database/           Migraciones, factories y seeders
resources/js/       Páginas y componentes React del sitio público
resources/views/    Vistas Blade, panel y plantillas de correo
routes/             Rutas web, autenticación y tareas programadas
tests/              Pruebas PHP y JavaScript
.github/            Workflow e imagen de pruebas aisladas
```

### Frontend

```bash
npm test
npm run build
```

`npm test` ejecuta las pruebas nativas de Node.js y las de Vitest con cobertura. Para trabajar con recarga en caliente, usa `npm run dev` o el comando conjunto `composer run dev`.

### PHP: entorno aislado obligatorio

Las pruebas de integración verifican la identidad de una base efímera antes de conectarse. **No apuntes PHPUnit a tu base local ni a producción**: ejecutar directamente `php artisan test` no sustituye el lanzador aislado.

[`run-isolated-php-tests.sh`](run-isolated-php-tests.sh) admite macOS con Colima, o Linux dentro de un runner de GitHub Actions. Requiere Docker CLI, las herramientas de sistema que comprueba el script, `vendor/` instalado y dos imágenes locales exportadas como archivos `.tar` con SHA-256 verificado.

Antes de ejecutarlo, configura estas variables con los archivos y referencias reales de tu entorno:

| Imagen | Variables obligatorias |
| --- | --- |
| PHP | `RENTACAR_PHP_IMAGE_ARCHIVE`, `RENTACAR_PHP_IMAGE_SHA256`, `RENTACAR_PHP_IMAGE_REF`, `RENTACAR_PHP_IMAGE_SOURCE` |
| PostgreSQL | `RENTACAR_POSTGRES_IMAGE_ARCHIVE`, `RENTACAR_POSTGRES_IMAGE_SHA256`, `RENTACAR_POSTGRES_IMAGE_REF`, `RENTACAR_POSTGRES_IMAGE_SOURCE` |

La receta de construcción, exportación y configuración está en [`.github/workflows/laravel-ci.yml`](.github/workflows/laravel-ci.yml); la imagen PHP se define en [`.github/ci/php-tests.Dockerfile`](.github/ci/php-tests.Dockerfile). Usa imágenes de la misma arquitectura que el host. El lanzador las carga en su entorno temporal, sin conectar los tests a las bases del host.

Con esos requisitos preparados:

```bash
# Suite PHP completa.
bash ./run-isolated-php-tests.sh tests

# Un archivo concreto; el lanzador recibe rutas, no opciones de PHPUnit.
bash ./run-isolated-php-tests.sh tests/Feature/VehicleCatalogTest.php

# PHP, JavaScript y build dentro del entorno aislado.
RENTACAR_RUN_JS_TESTS=true bash ./run-isolated-php-tests.sh tests
```

La última variante también necesita `node_modules/` instalado. `composer test` ejecuta la suite PHP mediante este mismo lanzador y después las pruebas JavaScript; por tanto, también requiere preparar las imágenes y variables.

### Cambios y CI

Trabaja a partir de `dev`, mantén los cambios acotados y acompaña los cambios de comportamiento con pruebas. `pendientes` contiene el trabajo de esa rama; no es un paquete ni un instalador independiente. Consulta el [workflow de CI](https://github.com/Lynx1548-dev/Proyecto-de-titulo/actions/workflows/laravel-ci.yml) para comprobar los resultados de la rama correspondiente.

CI instala las dependencias desde los lockfiles sin scripts de instalación, prepara imágenes PHP/PostgreSQL y ejecuta pruebas PHP, pruebas JavaScript y el build del frontend en aislamiento. No hay un flujo de publicación de paquetes ni releases automatizadas.

## Licencia

`composer.json` declara `MIT`, pero el repositorio no incluye un archivo `LICENSE` y GitHub no identifica una licencia del proyecto. **Falta confirmar la licencia aplicable y añadir su texto antes de presentar esta aplicación como software open source.** La licencia de Laravel y de las demás dependencias no sustituye esa decisión para el código del proyecto.
