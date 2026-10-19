# Guía de publicación

Esta guía define requisitos de despliegue sin asumir proveedor, dominio ni credenciales. **No hay un entorno de producción conectado**, por lo que los pasos marcados para verificar deben comprobarse en staging antes de publicar.

## Entorno y secretos

- Servir Laravel únicamente desde el directorio `public/`; no exponer la raíz del repositorio, `.env`, `vendor/`, `storage/` ni archivos de configuración. El proyecto incluye `public/.htaccess`; la regla equivalente depende del servidor que se elija.
- Inyectar la configuración desde el entorno o un gestor de secretos. No copiar secretos a Git ni a esta guía. `.env` y `.env.production` están excluidos por `.gitignore`; `.env.example` es sólo una plantilla local de desarrollo y **no** una configuración de producción.
- En publicación usar `APP_ENV=production`, `APP_DEBUG=false` y `APP_URL=https://<dominio-real>`. Generar una clave `APP_KEY` única para el entorno y conservarla entre despliegues; no regenerarla al desplegar.
- Proveer `DB_*` para la base elegida con una cuenta de aplicación de privilegio mínimo. No reutilizar el rol de pruebas ni permitirle acceso a la base de desarrollo.
- Para la revocación de sesiones de R04, usar `SESSION_DRIVER=database`. Con HTTPS, configurar `SESSION_SECURE_COOKIE=true`, mantener `SESSION_HTTP_ONLY=true` y `SESSION_SAME_SITE=lax`; dejar `SESSION_DOMAIN` sin definir salvo que el dominio real requiera compartir cookies entre subdominios.
- Mantener `env()` dentro de `config/`; la revisión del código no encontró lecturas directas desde `app/`, `routes/` o `bootstrap/`.
- Configurar un canal de logs observable, retención y acceso restringido. Elegir el nivel según la operación y no dejar trazas sensibles expuestas públicamente.

## Archivos, correo y tareas

- Las fotografías de vehículos usan el disco `public` y se guardan bajo `storage/app/public/vehicles`. Crear el enlace con `php artisan storage:link` cuando se use almacenamiento local y configurar permisos de escritura sólo para los directorios necesarios (`storage/` y `bootstrap/cache/`). Si se elige almacenamiento de objetos, configurar el disco y sus credenciales mediante variables de entorno.
- No dar por habilitado el correo por tener Laravel configurado: el valor de ejemplo usa `MAIL_MAILER=log`. Elegir y configurar un transporte/remitente de producción de forma controlada en R21; probar primero en staging o una bandeja de pruebas, sin enviar mensajes reales durante pruebas automatizadas.
- `routes/console.php` programa `maintenances:activate-due` cada minuto. En el servidor, instalar el scheduler de Laravel para ejecutar `php artisan schedule:run` cada minuto y comprobar `php artisan schedule:list`. Vigilar errores de ejecución. La prueba operacional del scheduler queda pendiente hasta tener staging.
- Revisar `QUEUE_CONNECTION` y desplegar un worker sólo si se configuran trabajos en cola; el transporte/worker de correo se decide en R21.

## Preparar un despliegue

1. Instalar dependencias de producción y compilar los assets en el pipeline de publicación (`composer install --no-dev --prefer-dist --optimize-autoloader`; en la etapa Node, `npm ci --include=dev` y `npm run build`).
2. Inyectar variables del entorno, verificar que `APP_KEY` ya exista y que `APP_DEBUG=false`; no ejecutar `composer setup` en producción porque su flujo está pensado para inicializar instalaciones y genera una clave.
3. Ejecutar `php artisan migrate --force` con respaldo y ventana de despliegue acordes al entorno.
4. Ejecutar `php artisan config:cache` después de inyectar la configuración. No modificar `.env` después de cachear sin reconstruir la caché de configuración.
5. Confirmar que el servidor web apunta a `public/`, que HTTPS funciona y que el proxy confiable está configurado según el proveedor real. No se puede validar `Host` ni encabezados de proxy hasta elegir proveedor/dominio.
6. Verificar en staging login, recuperación de contraseña, almacenamiento de fotografías, envío de correo controlado, logs y ejecución programada. No usar datos reales para esta prueba.

No ejecutar `php artisan db:seed` para crear cuentas ni fixtures de publicación. `DatabaseSeeder` queda intencionalmente vacío. Esta copia local tiene un `DevelopmentSeeder` y su prueba, ambos ignorados por Git; mientras estén presentes, el usuario de demostración puede cargarse con `php artisan db:seed --class=DevelopmentSeeder`. Crea `test@example.com` con contraseña `password`, rol de empleado, y rechaza entornos distintos de `local` o `testing`. Estas credenciales y archivos son sólo locales: no se distribuyen a otros clones ni se incluyen en despliegues. Las pruebas versionadas crean sus propios fixtures con factories.

## Primera cuenta administradora

No se crea una cuenta privilegiada durante migraciones o despliegues. Para el bootstrap inicial, una persona autorizada con acceso al servidor y a la base debe:

1. Ejecutar `php artisan make:filament-user --panel=admin` de forma interactiva en el servidor. Introducir nombre, correo y contraseña en los prompts; **no** pasar la contraseña con `--password` ni guardarla en historial, scripts o variables versionadas. Filament crea el usuario y el modelo Rentacar lo deja inicialmente como empleado.
2. En una sesión autenticada del cliente de base de datos, promover sólo ese correo exacto después de comprobarlo. Ejemplo para PostgreSQL:

   ```sql
   BEGIN;
   UPDATE users
   SET role = 'admin'
   WHERE email = 'correo-administrador@dominio-real'
     AND role = 'employee'
     AND is_active = true
   RETURNING id, email, role;
   ```

   Confirmar la transacción sólo si se devuelve exactamente una fila con el correo esperado y `role = 'admin'`; en otro caso, ejecutar `ROLLBACK` e investigar. No incluir contraseñas en SQL.

3. Verificar que esa cuenta puede ingresar al panel y administrar empleados; entregar sus credenciales por un canal seguro. No compartirlas en tickets, logs ni repositorios.

Este procedimiento es manual y requiere acceso controlado a la base; no es una automatización de despliegue. Los administradores adicionales requieren el mismo control explícito porque la gestión interna de empleados sólo crea cuentas con rol de empleado.

## Pendiente para el entorno real

Al definir hosting, dominio y transporte de correo, completar y registrar: configuración de proxy/host, cabeceras y cookies HTTPS, docroot efectivo, permisos/backups de almacenamiento, conexión de correo controlada, scheduler y monitorización. Esta guía no crea infraestructura ni publica el sitio.
