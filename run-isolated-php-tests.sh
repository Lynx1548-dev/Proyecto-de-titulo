#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

readonly max_file_size_bytes=67108864
# shortcut: the 8 GiB cap may reject larger trusted archives; increase only after checking their size and retaining the sandbox limits.
readonly max_vm_disk_gib=8

fail() {
    printf 'ERROR: %s\n' "$*" >&2
    exit 1
}

require_value() {
    local name="$1"
    if [[ -z "${!name:-}" ]]; then
        fail "Falta definir la variable requerida $name."
    fi
}

require_image_archive() {
    local archive_var="$1"
    local digest_var="$2"
    local archive="${!archive_var}"
    local expected_digest="${!digest_var}"
    local actual_digest

    [[ -f "$archive" && ! -L "$archive" ]] || fail "$archive_var debe apuntar a un archivo regular local, no a un symlink."
    [[ "$expected_digest" =~ ^[[:xdigit:]]{64}$ ]] || fail "$digest_var debe ser un SHA-256 hexadecimal de 64 caracteres."

    if [[ "$checksum_tool" == 'shasum' ]]; then
        actual_digest="$(shasum -a 256 "$archive" | awk '{ print $1 }')"
    else
        actual_digest="$(sha256sum "$archive" | awk '{ print $1 }')"
    fi
    actual_digest="$(printf '%s' "$actual_digest" | tr '[:upper:]' '[:lower:]')"
    expected_digest="$(printf '%s' "$expected_digest" | tr '[:upper:]' '[:lower:]')"
    [[ "$actual_digest" == "$expected_digest" ]] || fail "El SHA-256 de $archive_var no coincide; no se cargó ninguna imagen."
}

for variable in \
    RENTACAR_PHP_IMAGE_ARCHIVE RENTACAR_PHP_IMAGE_SHA256 RENTACAR_PHP_IMAGE_REF RENTACAR_PHP_IMAGE_SOURCE \
    RENTACAR_POSTGRES_IMAGE_ARCHIVE RENTACAR_POSTGRES_IMAGE_SHA256 RENTACAR_POSTGRES_IMAGE_REF RENTACAR_POSTGRES_IMAGE_SOURCE; do
    require_value "$variable"
done

runner_platform="$(uname -s)"
if [[ "$runner_platform" == 'Darwin' ]]; then
    runtime='colima'
    required_commands=(colima docker rsync shasum awk perl git tar grep wc)
elif [[ "$runner_platform" == 'Linux' && "${GITHUB_ACTIONS:-}" == 'true' && "${RUNNER_OS:-}" == 'Linux' ]]; then
    runtime='docker'
    required_commands=(docker rsync awk perl git tar grep wc)
else
    fail 'Solo se permiten macOS con Colima o un runner Linux de GitHub Actions.'
fi

run_js_tests="${RENTACAR_RUN_JS_TESTS:-false}"
[[ "$run_js_tests" == 'true' || "$run_js_tests" == 'false' ]] || fail 'RENTACAR_RUN_JS_TESTS debe ser true o false.'
sonar_test_report_dir="${RENTACAR_SONAR_TEST_REPORTS_DIR:-}"

for command_name in "${required_commands[@]}"; do
    command -v "$command_name" >/dev/null 2>&1 || fail "No está disponible el comando requerido: $command_name."
done

if command -v shasum >/dev/null 2>&1; then
    checksum_tool='shasum'
elif command -v sha256sum >/dev/null 2>&1; then
    checksum_tool='sha256sum'
else
    fail 'No está disponible shasum ni sha256sum.'
fi

for image_ref in "$RENTACAR_PHP_IMAGE_REF" "$RENTACAR_POSTGRES_IMAGE_REF"; do
    [[ "$image_ref" =~ ^[[:alnum:]_.:/@-]+$ ]] || fail "Referencia de imagen inválida: $image_ref"
done

require_image_archive RENTACAR_PHP_IMAGE_ARCHIVE RENTACAR_PHP_IMAGE_SHA256
require_image_archive RENTACAR_POSTGRES_IMAGE_ARCHIVE RENTACAR_POSTGRES_IMAGE_SHA256

project_root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
if [[ -n "$sonar_test_report_dir" ]]; then
    [[ "$run_js_tests" == 'true' && "$#" -eq 1 && "$1" == 'tests' ]] || fail 'Sonar test reports require the complete PHP suite and JavaScript tests in one run.'
    [[ "$sonar_test_report_dir" == /* && ! -L "$sonar_test_report_dir" ]] || fail 'RENTACAR_SONAR_TEST_REPORTS_DIR must be an absolute, non-symlink path.'
    mkdir -p "$sonar_test_report_dir"
    [[ ! -L "$sonar_test_report_dir" && -d "$sonar_test_report_dir" ]] || fail 'Sonar test report destination must be a real directory.'
fi
if command -v uuidgen >/dev/null 2>&1; then
    run_id="$(uuidgen | tr '[:upper:]' '[:lower:]' | tr -d '-')"
elif command -v php >/dev/null 2>&1; then
    run_id="$(php -r 'echo bin2hex(random_bytes(16));')"
else
    fail 'Se requiere uuidgen o PHP para crear el identificador temporal.'
fi
[[ "$run_id" =~ ^[[:xdigit:]]{32}$ ]] || fail 'No se pudo generar un identificador temporal válido.'
test_database="rentacar_testing_$run_id"
profile="rc-test-${run_id:0:16}"
php_container="rentacar-php-$run_id"
postgres_container="rentacar-pg-$run_id"
copy_container="rentacar-copy-$run_id"
app_volume="rentacar-app-$run_id"
app_volume_created=0
profile_created=0
scratch=''
docker_socket="$HOME/.colima/$profile/docker.sock"
docker_ready=0
docker_command=(docker)
if [[ "$runtime" == 'colima' ]]; then
    docker_command+=(--host "unix://$docker_socket")
fi

docker_in_vm() {
    if [[ "$runtime" == 'colima' ]]; then
        docker --host "unix://$docker_socket" "$@"
    else
        docker "$@"
    fi
}

if [[ "$runtime" == 'colima' ]]; then
    profiles="$(colima list 2>/dev/null || true)"
    if printf '%s\n' "$profiles" | awk -v wanted="$profile" 'NR > 1 && $1 == wanted { found = 1 } END { exit !found }'; then
        fail "El perfil temporal ya existe; no se tocará: $profile"
    fi
fi

tmp_root="$(cd -- "${TMPDIR:-/tmp}" && pwd -P)"
scratch="$(mktemp -d "$tmp_root/rentacar-isolated.XXXXXXXX")"
case "$scratch" in
    "$tmp_root"/rentacar-isolated.*) ;;
    *) fail 'La ruta temporal no coincide con el patrón esperado.' ;;
esac

cleanup() {
    local exit_status="$?"
    local cleanup_failed=0

    trap - EXIT INT TERM
    set +e

    if [[ "$docker_ready" -eq 1 ]]; then
        docker_in_vm rm -f "$php_container" "$postgres_container" "$copy_container" >/dev/null 2>&1 || true
        if [[ "$app_volume_created" -eq 1 ]]; then
            docker_in_vm volume rm "$app_volume" >/dev/null 2>&1 || true
        fi
    fi

    if [[ "$profile_created" -eq 1 ]]; then
        if ! colima delete "$profile" --force --data >/dev/null 2>&1; then
            printf 'ERROR: No se pudo eliminar el perfil temporal %s.\n' "$profile" >&2
            cleanup_failed=1
        fi
    fi

    if [[ -n "$scratch" && -d "$scratch" ]]; then
        case "$scratch" in
            "$tmp_root"/rentacar-isolated.*) rm -rf -- "$scratch" || cleanup_failed=1 ;;
            *) printf 'ERROR: No se elimina una ruta temporal inesperada: %s\n' "$scratch" >&2; cleanup_failed=1 ;;
        esac
    fi

    if [[ "$cleanup_failed" -eq 1 ]]; then
        exit_status=1
    fi

    exit "$exit_status"
}

trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

host_arch="$(uname -m)"
case "$host_arch" in
    arm64|aarch64) expected_arch='arm64'; colima_arch='aarch64' ;;
    x86_64|amd64) expected_arch='amd64'; colima_arch='x86_64' ;;
    *) fail "Arquitectura anfitriona no compatible: $host_arch" ;;
esac

if [[ "$runtime" == 'colima' ]]; then
    printf 'Preparando perfil temporal %s; no se conectará a bases del host.\n' "$profile"
    profile_created=1
    colima start "$profile" \
        --arch "$colima_arch" \
        --runtime docker \
        --cpu 2 \
        --memory 4 \
        --disk "$max_vm_disk_gib" \
        --root-disk "$max_vm_disk_gib" \
        --mount none \
        --ssh-agent=false \
        --ssh-config=false \
        --port-forwarder none \
        --hostname rc-test \
        --template=false \
        --binfmt=false \
        --activate=false \
        --save-config=false

    [[ -S "$docker_socket" ]] || fail 'Colima no creó el socket Docker del perfil temporal esperado.'
else
    printf 'Usando el daemon Docker efímero del runner Linux de GitHub Actions.\n'
fi

docker_in_vm info >/dev/null || fail 'No se pudo conectar al daemon Docker aislado.'
docker_ready=1
printf 'Cargando imágenes offline con archivo SHA-256 verificado.\n'
docker_in_vm image load --input "$RENTACAR_PHP_IMAGE_ARCHIVE"
docker_in_vm image load --input "$RENTACAR_POSTGRES_IMAGE_ARCHIVE"

php_image_id="$(docker_in_vm image inspect --format '{{.Id}}' "$RENTACAR_PHP_IMAGE_REF")" || fail 'La referencia PHP indicada no está en el archivo cargado.'
postgres_image_id="$(docker_in_vm image inspect --format '{{.Id}}' "$RENTACAR_POSTGRES_IMAGE_REF")" || fail 'La referencia PostgreSQL indicada no está en el archivo cargado.'

for image_id in "$php_image_id" "$postgres_image_id"; do
    image_platform="$(docker_in_vm image inspect --format '{{.Os}}/{{.Architecture}}' "$image_id")"
    [[ "$image_platform" == "linux/$expected_arch" ]] || fail "Arquitectura de imagen inesperada: $image_platform; se esperaba linux/$expected_arch."
done

php_version="$(
    docker_in_vm run --rm \
        --network none \
        --read-only \
        --memory 256m \
        --cpus 1 \
        --pids-limit 32 \
        --ulimit "fsize=$max_file_size_bytes:$max_file_size_bytes" \
        --tmpfs /tmp:rw,nosuid,nodev,noexec,size=32m,mode=1777 \
        --cap-drop ALL \
        --security-opt no-new-privileges \
        --entrypoint php "$php_image_id" \
        -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;'
)"
[[ "$php_version" == '8.5' ]] || fail "La imagen PHP debe ser 8.5; se encontró $php_version."
php_extensions="$(docker_in_vm run --rm \
    --network none \
    --read-only \
    --memory 256m \
    --cpus 1 \
    --pids-limit 32 \
    --ulimit "fsize=$max_file_size_bytes:$max_file_size_bytes" \
    --tmpfs /tmp:rw,nosuid,nodev,noexec,size=32m,mode=1777 \
    --cap-drop ALL \
    --security-opt no-new-privileges \
    --entrypoint php "$php_image_id" -m)"
for php_extension in gd intl pcntl pdo_pgsql posix; do
    printf '%s\n' "$php_extensions" | grep -Fxq "$php_extension" || fail "La imagen PHP no incluye $php_extension."
done
if ! docker_in_vm run --rm \
    --network none \
    --read-only \
    --memory 256m \
    --cpus 1 \
    --pids-limit 32 \
    --tmpfs /tmp:rw,nosuid,nodev,noexec,size=32m,mode=1777 \
    --cap-drop ALL \
    --security-opt no-new-privileges \
    --entrypoint php "$php_image_id" -r 'exit(function_exists("imagewebp") ? 0 : 1);'; then
    fail 'La extensión gd no tiene soporte para WebP.'
fi
if [[ "$run_js_tests" == 'true' ]]; then
    node_version="$(docker_in_vm run --rm --network none --read-only --entrypoint node "$php_image_id" --version)"
    [[ "$node_version" == v22.* ]] || fail "La imagen de pruebas debe incluir Node.js 22; se encontró $node_version."
    docker_in_vm run --rm --network none --read-only --entrypoint npm "$php_image_id" --version >/dev/null
fi
postgres_version="$(
    docker_in_vm run --rm \
        --network none \
        --read-only \
        --memory 256m \
        --cpus 1 \
        --pids-limit 32 \
        --ulimit "fsize=$max_file_size_bytes:$max_file_size_bytes" \
        --tmpfs /tmp:rw,nosuid,nodev,noexec,size=32m,mode=1777 \
        --tmpfs /var/run/postgresql:rw,nosuid,nodev,noexec,size=16m,mode=1777 \
        --cap-drop ALL \
        --security-opt no-new-privileges \
        --entrypoint postgres "$postgres_image_id" --version
)"
[[ "$postgres_version" == *' 17.'* ]] || fail "La imagen PostgreSQL debe ser versión 17; se encontró: $postgres_version"
printf 'PHP: %s (%s; %s)\nPostgreSQL: %s (%s; %s)\n' \
    "$RENTACAR_PHP_IMAGE_SOURCE" "$RENTACAR_PHP_IMAGE_REF" "$php_image_id" \
    "$RENTACAR_POSTGRES_IMAGE_SOURCE" "$RENTACAR_POSTGRES_IMAGE_REF" "$postgres_image_id"

printf 'Copiando código a un scratch temporal sin `.env`, credenciales ni datos de storage.\n'
[[ -d "$project_root/vendor" && ! -L "$project_root/vendor" ]] || fail 'Se requiere vendor/ local para no instalar dependencias durante la prueba.'
node_test_files=()
if [[ "$run_js_tests" == 'true' ]]; then
    [[ -d "$project_root/node_modules" && ! -L "$project_root/node_modules" ]] || fail 'Se requiere node_modules/ para las pruebas JS aisladas.'
    for js_test_path in "$project_root"/tests/js/*.test.js "$project_root"/tests/js/*.test.cjs; do
        [[ -f "$js_test_path" && ! -L "$js_test_path" ]] || continue
        node_test_files+=("${js_test_path#"$project_root"/}")
    done
fi
mkdir -p "$scratch/app/public/build" "$scratch/sonar-test-reports"
source_list="$scratch/source-files.nul"
source_manifest="$scratch/copy-files.nul"
git -C "$project_root" ls-files -co --exclude-standard -z > "$source_list" || fail 'No se pudo enumerar el código local.'
: > "$source_manifest"
while IFS= read -r -d '' relative_path; do
    case "$relative_path" in
        *$'\n'*) fail 'No se admiten nombres de archivo con saltos de línea en el workspace.' ;;
    esac
    if [[ -e "$project_root/$relative_path" || -L "$project_root/$relative_path" ]]; then
        printf '%s\n' "$relative_path" >> "$source_manifest"
    fi
done < "$source_list"
rsync -a --files-from="$source_manifest" \
    --safe-links \
    --exclude='.git/' \
    --exclude='.env*' \
    --exclude='*.pem' \
    --exclude='*.key' \
    --exclude='*.p12' \
    --exclude='*.pfx' \
    --exclude='*.sql' \
    --exclude='*.sqlite' \
    --exclude='*.sqlite3' \
    --exclude='*.dump' \
    --exclude='*.backup' \
    --exclude='.phpunit.result.cache' \
    --exclude='.phpunit.cache/' \
    --exclude='storage/' \
    --exclude='bootstrap/cache/' \
    --exclude='node_modules/' \
    --exclude='public/storage' \
    --exclude='auditoria-seguridad/' \
    --exclude='INFORME_PRUEBA_Q01_RF10_2026-10-20.md' \
    "$project_root/" "$scratch/app/"
rsync -a \
    --safe-links \
    --exclude='.git/' --exclude='.env*' \
    --exclude='*.pem' --exclude='*.key' --exclude='*.p12' --exclude='*.pfx' \
    --exclude='*.sql' --exclude='*.sqlite' --exclude='*.sqlite3' --exclude='*.dump' --exclude='*.backup' \
    "$project_root/vendor/" "$scratch/app/vendor/"
if [[ "$run_js_tests" == 'true' ]]; then
    rsync -a --safe-links "$project_root/node_modules/" "$scratch/app/node_modules/"
    mkdir -p "$scratch/app/node_modules/.vite-temp"
fi

: > "$scratch/app/.env"
chmod 644 "$scratch/app/.env"
mkdir -p \
    "$scratch/app/storage/app/public" \
    "$scratch/app/storage/framework/cache/data" \
    "$scratch/app/storage/framework/sessions" \
    "$scratch/app/storage/framework/testing/disks/public" \
    "$scratch/app/storage/framework/testing/disks/other" \
    "$scratch/app/storage/framework/views" \
    "$scratch/app/storage/logs" \
    "$scratch/app/bootstrap/cache" \
    "$scratch/app/.phpunit.cache"

printf 'Iniciando PostgreSQL efímero en namespace sin red externa.\n'
docker_in_vm run --detach \
    --name "$postgres_container" \
    --network none \
    --read-only \
    --memory 1g \
    --cpus 1 \
    --pids-limit 128 \
    --ulimit "fsize=$max_file_size_bytes:$max_file_size_bytes" \
    --security-opt no-new-privileges \
    --tmpfs /tmp:rw,nosuid,nodev,noexec,size=32m,mode=1777 \
    --tmpfs /var/run/postgresql:rw,nosuid,nodev,noexec,size=16m,mode=1777 \
    --tmpfs /var/lib/postgresql/data:rw,nosuid,nodev,noexec,size=536870912,mode=1777 \
    --env POSTGRES_USER=postgres \
    --env POSTGRES_DB=postgres \
    --env POSTGRES_HOST_AUTH_METHOD=trust \
    "$postgres_image_id" \
    postgres -c listen_addresses=127.0.0.1 >/dev/null

postgres_ready=0
for _ in {1..60}; do
    if docker_in_vm exec "$postgres_container" pg_isready -h 127.0.0.1 -U postgres -d postgres >/dev/null 2>&1; then
        postgres_ready=1
        break
    fi
    sleep 1
done
[[ "$postgres_ready" -eq 1 ]] || fail 'PostgreSQL temporal no estuvo listo en 60 segundos.'
docker_in_vm exec "$postgres_container" psql -v ON_ERROR_STOP=1 -U postgres -d postgres \
    -c 'CREATE ROLE rentacar_testing LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION;'
docker_in_vm exec "$postgres_container" psql -v ON_ERROR_STOP=1 -U postgres -d postgres \
    -c "CREATE DATABASE \"$test_database\" OWNER rentacar_testing;"
role_is_superuser="$(docker_in_vm exec "$postgres_container" psql -At -U postgres -d postgres -c "SELECT rolsuper FROM pg_roles WHERE rolname = 'rentacar_testing'")"
[[ "$role_is_superuser" == 'f' ]] || fail 'El rol de prueba no quedó como no-superusuario.'

printf 'Preparando el volumen de código inmutable dentro de la VM.\n'
docker_in_vm volume create "$app_volume" >/dev/null
app_volume_created=1
docker_in_vm run --detach \
    --name "$copy_container" \
    --network none \
    --read-only \
    --memory 512m \
    --cpus 1 \
    --pids-limit 64 \
    --ulimit "fsize=$max_file_size_bytes:$max_file_size_bytes" \
    --cap-drop ALL \
    --security-opt no-new-privileges \
    --mount "type=volume,source=$app_volume,target=/app" \
    --tmpfs /tmp:rw,nosuid,nodev,noexec,size=32m,mode=1777 \
    --entrypoint /bin/sh \
    "$php_image_id" -c 'sleep 2147483647' >/dev/null
if tar --version 2>&1 | grep -q 'GNU tar'; then
    tar_owner_flags=(--owner=0 --group=0 --numeric-owner)
else
    tar_owner_flags=(--uid 0 --gid 0)
fi
COPYFILE_DISABLE=1 tar "${tar_owner_flags[@]}" --no-acls --no-xattrs -cf - -C "$scratch/app" . \
    | docker_in_vm cp - "$copy_container:/app"
docker_in_vm exec --user 0:0 "$copy_container" /bin/sh -c \
    'test ! -e /app/.phpunit.result.cache && \
        test ! -L /app/.phpunit.result.cache && \
        ln -s /tmp/phpunit.result.cache /app/.phpunit.result.cache && \
        chmod -R a+rX /app && \
        chmod -R a-w /app'
docker_in_vm rm -f "$copy_container" >/dev/null

printf 'Iniciando contenedor PHP aislado con raíz y código de solo lectura.\n'
php_container_args=(
    run --detach
    --name "$php_container"
    --network "container:$postgres_container"
    --read-only
    --memory 2g
    --cpus 2
    --pids-limit 128
    --ulimit "fsize=$max_file_size_bytes:$max_file_size_bytes"
    --cap-drop ALL
    --security-opt no-new-privileges
    --mount "type=volume,source=$app_volume,target=/app,readonly"
    --tmpfs /tmp:rw,nosuid,nodev,noexec,size=256m,mode=1777
    --tmpfs /app/storage:rw,nosuid,nodev,noexec,size=128m,mode=1777
    --tmpfs /app/bootstrap/cache:rw,nosuid,nodev,noexec,size=32m,mode=1777
    --tmpfs /app/.phpunit.cache:rw,nosuid,nodev,noexec,size=32m,mode=1777
    --tmpfs /app/public/build:rw,nosuid,nodev,noexec,size=128m,mode=1777
)
if [[ "$run_js_tests" == 'true' ]]; then
    php_container_args+=(--tmpfs /app/node_modules/.vite-temp:rw,nosuid,nodev,noexec,size=16m,mode=1777)
fi
php_container_args+=(--entrypoint /bin/sh "$php_image_id" -c 'sleep 2147483647')
docker_in_vm "${php_container_args[@]}" >/dev/null

pg_id="$(docker_in_vm inspect --format '{{.Id}}' "$postgres_container")"
pg_network="$(docker_in_vm inspect --format '{{.HostConfig.NetworkMode}}' "$postgres_container")"
php_network="$(docker_in_vm inspect --format '{{.HostConfig.NetworkMode}}' "$php_container")"
pg_binds="$(docker_in_vm inspect --format '{{json .HostConfig.Binds}}' "$postgres_container")"
php_binds="$(docker_in_vm inspect --format '{{json .HostConfig.Binds}}' "$php_container")"
pg_ports="$(docker_in_vm inspect --format '{{json .HostConfig.PortBindings}}' "$postgres_container")"
php_ports="$(docker_in_vm inspect --format '{{json .HostConfig.PortBindings}}' "$php_container")"
pg_privileged="$(docker_in_vm inspect --format '{{.HostConfig.Privileged}}' "$postgres_container")"
php_privileged="$(docker_in_vm inspect --format '{{.HostConfig.Privileged}}' "$php_container")"
pg_rootfs_readonly="$(docker_in_vm inspect --format '{{.HostConfig.ReadonlyRootfs}}' "$postgres_container")"
php_rootfs_readonly="$(docker_in_vm inspect --format '{{.HostConfig.ReadonlyRootfs}}' "$php_container")"
php_app_mount_rw="$(docker_in_vm inspect --format '{{range .Mounts}}{{if eq .Destination "/app"}}{{.RW}}{{end}}{{end}}' "$php_container")"
pg_fsize="$(docker_in_vm inspect --format '{{range .HostConfig.Ulimits}}{{if eq .Name "fsize"}}{{.Soft}}:{{.Hard}}{{end}}{{end}}' "$postgres_container")"
php_fsize="$(docker_in_vm inspect --format '{{range .HostConfig.Ulimits}}{{if eq .Name "fsize"}}{{.Soft}}:{{.Hard}}{{end}}{{end}}' "$php_container")"
[[ "$pg_network" == 'none' && "$php_network" == "container:$pg_id" ]] || fail 'La topología de red no coincide con la configuración aislada.'
[[ "$pg_binds" == 'null' || "$pg_binds" == '[]' ]] || fail 'PostgreSQL tiene bind mounts inesperados.'
[[ "$php_binds" == 'null' || "$php_binds" == '[]' ]] || fail 'PHP tiene bind mounts inesperados.'
[[ "$pg_ports" == 'null' || "$pg_ports" == '[]' || "$pg_ports" == '{}' ]] || fail 'PostgreSQL tiene puertos publicados inesperados.'
[[ "$php_ports" == 'null' || "$php_ports" == '[]' || "$php_ports" == '{}' ]] || fail 'PHP tiene puertos publicados inesperados.'
[[ "$pg_privileged" == 'false' && "$php_privileged" == 'false' ]] || fail 'Un contenedor tiene privilegios inesperados.'
[[ "$pg_rootfs_readonly" == 'true' && "$php_rootfs_readonly" == 'true' ]] || fail 'La raíz de un contenedor no está montada como solo lectura.'
[[ "$php_app_mount_rw" == 'false' ]] || fail 'El código PHP no está montado como solo lectura.'
[[ "$pg_fsize" == "$max_file_size_bytes:$max_file_size_bytes" && \
    "$php_fsize" == "$max_file_size_bytes:$max_file_size_bytes" ]] || fail 'El límite de tamaño de archivo no coincide con el máximo configurado.'

printf 'Preparando scratch escribible en tmpfs para las pruebas.\n'
docker_in_vm exec --user 0:0 "$php_container" /bin/sh -c \
    'mkdir -p \
        /tmp/home \
        /tmp/sonar-test-reports \
        /app/storage/app/public \
        /app/storage/framework/cache/data \
        /app/storage/framework/sessions \
        /app/storage/framework/testing/disks/public \
        /app/storage/framework/testing/disks/other \
        /app/storage/framework/views \
        /app/storage/logs \
        /app/bootstrap/cache \
        /app/.phpunit.cache && \
        chmod -R a+rwX /app/storage /app/bootstrap/cache /app/.phpunit.cache && \
        chmod 1777 /tmp/home /tmp/sonar-test-reports'

printf 'Verificando loopback y base vacía desde el proceso PHP aislado.\n'
docker_in_vm exec --user 65532:65532 --env "RENTACAR_TEST_DATABASE=$test_database" "$php_container" php -r '
    $interfaces = array_values(array_diff(scandir("/sys/class/net"), [".", ".."]));
    if ($interfaces !== ["lo"]) {
        throw new RuntimeException("El contenedor PHP tiene interfaces de red inesperadas.");
    }
    $database = getenv("RENTACAR_TEST_DATABASE");
    if (! is_string($database) || ! preg_match("/\\Arentacar_testing_[a-f0-9]{32}\\z/", $database)) {
        throw new RuntimeException("El nombre de base temporal no tiene el formato esperado.");
    }
    $connection = new PDO("pgsql:host=127.0.0.1;port=5432;dbname=$database", "rentacar_testing", "", [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $identity = $connection->query("SELECT current_database() AS database, current_user AS role, host(inet_server_addr()) AS address, inet_server_port() AS port")->fetch(PDO::FETCH_ASSOC);
    $tables = $connection->query("SELECT count(*) FROM pg_tables WHERE schemaname = " . $connection->quote("public"))->fetchColumn();
    if ($identity["database"] !== $database || $identity["role"] !== "rentacar_testing" || $identity["address"] !== "127.0.0.1" || (int) $identity["port"] !== 5432 || (int) $tables !== 0) {
        throw new RuntimeException("La base temporal no está vacía o su identidad es inesperada.");
    }
    echo json_encode($identity, JSON_THROW_ON_ERROR), PHP_EOL;
'

printf 'Verificando que una configuración fija de base de datos sea rechazada antes de conectarse.\n'
if guard_output="$(
    docker_in_vm exec --user 65532:65532 --workdir /app "$php_container" \
        /usr/bin/env -i \
        PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin \
        HOME=/tmp/home \
        TMPDIR=/tmp \
        DB_DATABASE=rentacar_testing \
        php artisan test --compact tests/Feature/ActivityLogTest.php 2>&1
)"; then
    fail 'La configuración fija rentacar_testing no fue rechazada por el guard.'
fi
[[ "$guard_output" == *'Tests require the unique PostgreSQL database created by the isolated launcher.'* ]] || fail 'El guard rechazó la configuración fija por una causa distinta a la esperada.'
printf 'Configuración fija rechazada antes de tocar la base.\n'

test_targets=(tests/Feature/Filament/EditVehicleTest.php tests/Feature/Auth/PasswordConfirmationTest.php)
if [[ "$#" -gt 0 ]]; then
    test_targets=("$@")
fi

for test_file in "${test_targets[@]}"; do
    [[ "$test_file" =~ ^tests(/[-[:alnum:]_]+)*(\.php)?$ ]] || fail "Ruta de prueba no permitida: $test_file"
    [[ -e "$project_root/$test_file" && ! -L "$project_root/$test_file" ]] || fail "No existe una ruta de prueba regular: $test_file"
    printf 'Ejecutando %s.\n' "$test_file"
    php_test_args=(php artisan test --compact)
    if [[ -n "$sonar_test_report_dir" ]]; then
        php_test_args=(vendor/bin/phpunit --configuration=phpunit.xml --log-junit=/tmp/sonar-test-reports/phpunit.xml)
    fi
    php_test_args+=("$test_file")
    run_status=0
    perl -e 'my $seconds = shift; alarm $seconds; exec @ARGV or die $!;' 300 \
        "${docker_command[@]}" exec \
        --user 65532:65532 \
        --workdir /app \
        "$php_container" \
        /usr/bin/env -i \
        PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin \
        HOME=/tmp/home \
        TMPDIR=/tmp \
        DB_DATABASE="$test_database" \
        RENTACAR_TEST_DATABASE="$test_database" \
        "${php_test_args[@]}" || run_status=$?

    if [[ "$run_status" -ne 0 ]]; then
        fail "La prueba $test_file terminó con código $run_status. Se limpiarán los recursos temporales."
    fi
done

if [[ "$run_js_tests" == 'true' ]]; then
    for npm_command in test build; do
        printf 'Ejecutando npm %s dentro del contenedor aislado.\n' "$npm_command"
        run_status=0
        if [[ "$npm_command" == 'test' && -n "$sonar_test_report_dir" ]]; then
            js_report_index=0
            for js_test_file in "${node_test_files[@]}"; do
                js_report_index=$((js_report_index + 1))
                perl -e 'my $seconds = shift; alarm $seconds; exec @ARGV or die $!;' 300 \
                    "${docker_command[@]}" exec --user 65532:65532 --workdir /app "$php_container" \
                    /usr/bin/env -i \
                    PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin \
                    HOME=/tmp/home TMPDIR=/tmp CI=true \
                    node --test --test-reporter=spec --test-reporter=junit \
                        --test-reporter-destination=stdout \
                        --test-reporter-destination="/tmp/sonar-test-reports/javascript-$js_report_index.xml" \
                        "$js_test_file" || { run_status=$?; break; }
            done
        elif [[ "$npm_command" == 'test' ]]; then
            perl -e 'my $seconds = shift; alarm $seconds; exec @ARGV or die $!;' 300 \
                "${docker_command[@]}" exec --user 65532:65532 --workdir /app "$php_container" \
                /usr/bin/env -i \
                PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin \
                HOME=/tmp/home TMPDIR=/tmp CI=true npm test || run_status=$?
        else
            perl -e 'my $seconds = shift; alarm $seconds; exec @ARGV or die $!;' 300 \
                "${docker_command[@]}" exec --user 65532:65532 --workdir /app "$php_container" \
                /usr/bin/env -i \
                PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin \
                HOME=/tmp/home TMPDIR=/tmp CI=true npm run build || run_status=$?
        fi
        if [[ "$run_status" -ne 0 ]]; then
            fail "npm $npm_command terminó con código $run_status. Se limpiarán los recursos temporales."
        fi
        if [[ "$npm_command" == 'test' && -n "$sonar_test_report_dir" ]]; then
            report_path=/tmp/sonar-test-reports/phpunit.xml
            docker_in_vm exec "$php_container" test -f "$report_path"
            docker_in_vm exec "$php_container" test ! -L "$report_path"
            docker_in_vm exec "$php_container" cat "$report_path" > "$scratch/sonar-test-reports/phpunit.xml"
            js_report_index=0
            for js_test_file in "${node_test_files[@]}"; do
                js_report_index=$((js_report_index + 1))
                report_name="javascript-$js_report_index.xml"
                report_path="/tmp/sonar-test-reports/$report_name"
                docker_in_vm exec "$php_container" test -f "$report_path"
                docker_in_vm exec "$php_container" test ! -L "$report_path"
                docker_in_vm exec "$php_container" cat "$report_path" > "$scratch/sonar-test-reports/$report_name"
            done
            printf '%s\n' "${node_test_files[@]}" > "$scratch/sonar-test-reports/javascript-test-files.txt"
            for report in "$scratch/sonar-test-reports"/*.xml; do
                [[ -f "$report" && ! -L "$report" ]] || fail 'El reporte Sonar no es un archivo regular.'
                report_size="$(wc -c < "$report")"
                [[ "$report_size" -le "$max_file_size_bytes" ]] || fail 'El reporte Sonar supera el límite de tamaño permitido.'
            done
            [[ -f "$scratch/sonar-test-reports/phpunit.xml" && -f "$scratch/sonar-test-reports/javascript-test-files.txt" ]] || fail 'Faltan el reporte PHPUnit o el manifiesto JavaScript.'
            for report_name in phpunit.xml javascript-test-files.txt; do
                [[ ! -L "$sonar_test_report_dir/$report_name" ]] || fail "El destino del reporte es un symlink: $report_name."
                cp "$scratch/sonar-test-reports/$report_name" "$sonar_test_report_dir/$report_name"
            done
            for js_report_index in "${!node_test_files[@]}"; do
                js_report_index=$((js_report_index + 1))
                report_name="javascript-$js_report_index.xml"
                [[ ! -L "$sonar_test_report_dir/$report_name" ]] || fail "El destino del reporte es un symlink: $report_name."
                cp "$scratch/sonar-test-reports/$report_name" "$sonar_test_report_dir/$report_name"
            done
            printf 'Reportes PHPUnit y JavaScript exportados para SonarQube.\n'
        fi
    done
fi

printf 'Pruebas terminadas; la limpieza del entorno aislado y scratch se ejecutará ahora.\n'
