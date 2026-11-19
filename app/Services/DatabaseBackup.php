<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

class DatabaseBackup
{
    /**
     * Hourly runs with a 22-hour threshold keep finished copies under 24 hours apart and retry failures.
     */
    public const DUE_AFTER_HOURS = 22;

    public const MAX_AGE_HOURS = 24;

    /** @return list<string> */
    public function versions(): array
    {
        $paths = array_filter(File::glob($this->path('rentacar-*.dump')), fn (string $path): bool => $this->isVersion(basename($path)) && is_file($path) && ! is_link($path));
        rsort($paths, SORT_STRING);

        return array_values(array_map('basename', $paths));
    }

    public function latestCreatedAt(): ?Carbon
    {
        $latest = $this->versions()[0] ?? null;

        return $latest === null ? null : Carbon::createFromFormat('Ymd\THisu\Z', substr($latest, 9, 22), 'UTC');
    }

    public function isDue(): bool
    {
        $latest = $this->latestCreatedAt();

        return $latest === null || $latest->lessThanOrEqualTo(now()->subHours(self::DUE_AFTER_HOURS));
    }

    public function isOverdue(): bool
    {
        $latest = $this->latestCreatedAt();

        return $latest === null || $latest->lessThanOrEqualTo(now()->subHours(self::MAX_AGE_HOURS));
    }

    public function create(bool $onlyIfDue): ?string
    {
        File::ensureDirectoryExists($this->path(), 0700);
        $lock = fopen($this->path('.lock'), 'c');
        if ($lock === false) {
            throw new RuntimeException('No se pudo abrir el bloqueo de respaldos.');
        }

        $temporary = $this->path('.pending.dump');
        try {
            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                return null;
            }
            if ($onlyIfDue && ! $this->isDue()) {
                return null;
            }

            try {
                File::delete($temporary);
                File::put($temporary, '');
                File::chmod($temporary, 0600);
                $connection = $this->connection(DB::getDefaultConnection());
                $this->run('pg_dump', ['--format=custom', '--no-password', '--file', $temporary], $connection);
                $this->run('pg_restore', ['--list', $temporary], $connection);
                $version = 'rentacar-'.now('UTC')->format('Ymd\THisu\Z').'.dump';
                if (! File::move($temporary, $this->path($version))) {
                    throw new RuntimeException('No se pudo guardar el respaldo terminado.');
                }

                return $version;
            } finally {
                File::delete($temporary);
            }
        } finally {
            fclose($lock);
        }
    }

    /**
     * Restores into the dedicated `backup_restore` connection and returns row counts per table for both databases.
     *
     * @return array<string, array{source: ?int, restored: ?int}>
     */
    public function restore(string $version): array
    {
        if (! in_array($version, $this->versions(), true)) {
            throw new RuntimeException('La versión de respaldo no existe.');
        }

        $target = $this->connection('backup_restore');
        $this->ensureIsolatedEmptyTarget();

        $this->run('pg_restore', [
            '--dbname', $target['database'], '--no-password', '--exit-on-error', '--single-transaction', '--no-owner', '--no-privileges', $this->path($version),
        ], $target);

        $sourceCounts = $this->tableCounts(DB::getDefaultConnection());
        $restoredCounts = $this->tableCounts('backup_restore');
        $comparison = [];
        foreach (array_unique([...array_keys($sourceCounts), ...array_keys($restoredCounts)]) as $table) {
            $comparison[$table] = ['source' => $sourceCounts[$table] ?? null, 'restored' => $restoredCounts[$table] ?? null];
        }
        ksort($comparison);

        return $comparison;
    }

    private function ensureIsolatedEmptyTarget(): void
    {
        $identity = 'SELECT current_database() AS database, host(inet_server_addr()) AS address, inet_server_port() AS port';
        $sourceIdentity = DB::connection(DB::getDefaultConnection())->selectOne($identity);
        $targetIdentity = DB::connection('backup_restore')->selectOne($identity);
        if ((array) $sourceIdentity == (array) $targetIdentity) {
            throw new RuntimeException('La base de restauración no puede ser la base de la aplicación.');
        }

        $relations = DB::connection('backup_restore')->selectOne(
            "SELECT count(*) AS total FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace WHERE n.nspname NOT IN ('pg_catalog', 'information_schema') AND n.nspname NOT LIKE 'pg\\_toast%' AND n.nspname NOT LIKE 'pg\\_temp\\_%'"
        );
        if ((int) $relations->total !== 0) {
            throw new RuntimeException('La base de restauración debe estar vacía.');
        }
    }

    /** @return array<string, int> */
    private function tableCounts(string $connectionName): array
    {
        $database = DB::connection($connectionName);
        $tables = $database->select(
            "SELECT table_schema, table_name FROM information_schema.tables WHERE table_type = 'BASE TABLE' AND table_schema NOT IN ('pg_catalog', 'information_schema')"
        );

        $counts = [];
        foreach ($tables as $table) {
            $quoted = '"'.str_replace('"', '""', $table->table_schema).'"."'.str_replace('"', '""', $table->table_name).'"';
            $counts["{$table->table_schema}.{$table->table_name}"] = (int) $database->selectOne("SELECT count(*) AS total FROM {$quoted}")->total;
        }

        return $counts;
    }

    private function path(string $file = ''): string
    {
        $directory = config('database.backups.path') ?: storage_path('app/private/database-backups');

        return $file === '' ? $directory : $directory.DIRECTORY_SEPARATOR.$file;
    }

    private function isVersion(string $name): bool
    {
        return preg_match('/\Arentacar-[0-9]{8}T[0-9]{12}Z\.dump\z/', $name) === 1;
    }

    /** @return array{database: string, host: string, port: int|string, username: string, password: ?string, sslmode?: string} */
    private function connection(string $name): array
    {
        $connection = DB::connection($name)->getConfig();
        if (($connection['driver'] ?? null) !== 'pgsql') {
            throw new RuntimeException('Los respaldos requieren una conexión PostgreSQL.');
        }
        foreach (['host', 'port', 'database', 'username'] as $key) {
            if (blank($connection[$key] ?? null)) {
                throw new RuntimeException("Falta configurar {$key} en la conexión {$name}.");
            }
        }

        return $connection;
    }

    /**
     * @param  list<string>  $arguments
     * @param  array{database: string, host: string, port: int|string, username: string, password: ?string, sslmode?: string}  $connection
     */
    private function run(string $tool, array $arguments, array $connection): void
    {
        $configuredDirectory = config('database.backups.pg_bin');
        $windowsDirectories = PHP_OS_FAMILY === 'Windows'
            ? (glob((getenv('ProgramFiles') ?: 'C:/Program Files').'/PostgreSQL/*/bin', GLOB_ONLYDIR) ?: [])
            : [];
        usort($windowsDirectories, fn (string $left, string $right): int => strnatcmp($right, $left));
        $executable = $configuredDirectory
            ? $configuredDirectory.DIRECTORY_SEPARATOR.$tool.(PHP_OS_FAMILY === 'Windows' ? '.exe' : '')
            : (new ExecutableFinder)->find($tool, null, $windowsDirectories);

        if (! $executable || ! is_file($executable)) {
            throw new RuntimeException("No se encontró {$tool}. Configura BACKUP_PG_BIN con el directorio bin de PostgreSQL.");
        }

        Process::timeout(1800)->env([
            'PGHOST' => $connection['host'],
            'PGPORT' => (string) $connection['port'],
            'PGUSER' => $connection['username'],
            'PGPASSWORD' => $connection['password'] ?? '',
            'PGDATABASE' => $connection['database'],
            'PGSSLMODE' => $connection['sslmode'] ?? 'prefer',
        ])->run([$executable, ...$arguments])->throw();
    }
}
