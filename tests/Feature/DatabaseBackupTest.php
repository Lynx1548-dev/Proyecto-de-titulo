<?php

namespace Tests\Feature;

use App\Services\DatabaseBackup;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Tests\TestCase;

class DatabaseBackupTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().'/rentacar-backup-test-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($this->directory.'/bin');
        File::put($this->directory.'/bin/pg_dump', '');
        File::put($this->directory.'/bin/pg_restore', '');
        config([
            'database.backups.path' => $this->directory.'/copies',
            'database.backups.pg_bin' => $this->directory.'/bin',
        ]);
        $this->travelTo(Carbon::parse('2026-11-19 06:00:00 UTC'));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    public function test_backup_publishes_a_private_dated_copy_after_dump_and_archive_check(): void
    {
        Process::fake();

        $this->artisan('db:backup')
            ->expectsOutputToContain('Respaldo guardado: rentacar-20261119T060000000000Z.dump')
            ->assertSuccessful();

        $copy = $this->directory.'/copies/rentacar-20261119T060000000000Z.dump';
        $this->assertFileExists($copy);
        $this->assertSame(0600, fileperms($copy) & 0777);
        $this->assertFileDoesNotExist($this->directory.'/copies/.pending.dump');
        Process::assertRanTimes(fn (PendingProcess $process): bool => $process->command[0] === $this->directory.'/bin/pg_dump'
            && $process->command[1] === '--format=custom'
            && $process->environment['PGDATABASE'] === config('database.connections.pgsql.database'), 1);
        Process::assertRanTimes(fn (PendingProcess $process): bool => $process->command[0] === $this->directory.'/bin/pg_restore'
            && $process->command[1] === '--list', 1);
    }

    public function test_backup_dumps_the_database_resolved_from_database_url(): void
    {
        config(['database.connections.pgsql.url' => 'pgsql://url_user:url_secret@url-host:6543/url_database']);
        DB::purge('pgsql');
        Process::fake();

        $this->artisan('db:backup')->assertSuccessful();

        Process::assertRan(fn (PendingProcess $process): bool => $process->command[0] === $this->directory.'/bin/pg_dump'
            && $process->environment['PGHOST'] === 'url-host'
            && $process->environment['PGPORT'] === '6543'
            && $process->environment['PGUSER'] === 'url_user'
            && $process->environment['PGPASSWORD'] === 'url_secret'
            && $process->environment['PGDATABASE'] === 'url_database');
    }

    public function test_empty_backup_path_falls_back_to_private_storage(): void
    {
        config(['database.backups.path' => '']);
        Process::fake();

        $this->artisan('db:backup')->assertSuccessful();

        $copy = storage_path('app/private/database-backups/rentacar-20261119T060000000000Z.dump');
        $this->assertFileExists($copy);
        File::delete($copy);
    }

    public function test_failed_dump_keeps_previous_copy_and_publishes_nothing(): void
    {
        $previous = $this->directory.'/copies/rentacar-20261118T060000000000Z.dump';
        File::ensureDirectoryExists(dirname($previous));
        File::put($previous, 'copia válida');
        Process::fake(['*pg_dump*' => Process::result(errorOutput: 'No space left on device', exitCode: 1)]);

        $this->assertThrows(fn () => $this->artisan('db:backup')->run());

        $this->assertSame(['rentacar-20261118T060000000000Z.dump'], app(DatabaseBackup::class)->versions());
        $this->assertSame('copia válida', File::get($previous));
        $this->assertFileDoesNotExist($this->directory.'/copies/.pending.dump');
    }

    public function test_scheduled_backup_skips_recent_copy_and_runs_after_22_hours(): void
    {
        Process::fake();
        $this->artisan('db:backup --if-due')->assertSuccessful();

        $this->travel(21)->hours();
        $this->artisan('db:backup --if-due')->assertSuccessful();
        $this->assertCount(1, app(DatabaseBackup::class)->versions());

        $this->travel(1)->hours();
        $this->artisan('db:backup --if-due')->assertSuccessful();
        $this->assertSame(['rentacar-20261120T040000000000Z.dump', 'rentacar-20261119T060000000000Z.dump'], app(DatabaseBackup::class)->versions());

        $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains($event->command, 'db:backup --if-due'));
        $this->assertSame('0 * * * *', $event->expression);
    }

    public function test_listing_fails_when_latest_copy_is_older_than_24_hours(): void
    {
        $this->artisan('db:backup:list')->expectsOutputToContain('No hay un respaldo de las últimas 24 horas.')->assertFailed();

        Process::fake();
        $this->artisan('db:backup')->assertSuccessful();
        $this->artisan('db:backup:list')->expectsOutputToContain('rentacar-20261119T060000000000Z.dump')->assertSuccessful();

        $this->travel(24)->hours();
        $this->artisan('db:backup:list')->assertFailed();
    }

    public function test_restore_rejects_the_application_database_without_running_pg_restore(): void
    {
        File::ensureDirectoryExists($this->directory.'/copies');
        File::put($this->directory.'/copies/rentacar-20261119T060000000000Z.dump', 'copia válida');
        Process::fake();
        config(['database.connections.backup_restore' => config('database.connections.pgsql')]);

        $this->assertThrows(
            fn () => $this->artisan('db:backup:restore', ['version' => 'rentacar-20261119T060000000000Z.dump'])->run(),
            RuntimeException::class,
            'La base de restauración no puede ser la base de la aplicación.',
        );

        Process::assertNothingRan();
    }

    public function test_restore_requires_a_configured_target_connection(): void
    {
        File::ensureDirectoryExists($this->directory.'/copies');
        File::put($this->directory.'/copies/rentacar-20261119T060000000000Z.dump', 'copia válida');
        Process::fake();
        config(['database.connections.backup_restore' => [...config('database.connections.pgsql'), 'database' => null]]);

        $this->assertThrows(
            fn () => $this->artisan('db:backup:restore', ['version' => 'rentacar-20261119T060000000000Z.dump'])->run(),
            RuntimeException::class,
            'Falta configurar database en la conexión backup_restore.',
        );

        Process::assertNothingRan();
    }

    public function test_restore_succeeds_when_every_table_count_matches(): void
    {
        $this->mock(DatabaseBackup::class)->shouldReceive('restore')->once()->with('rentacar-20261119T060000000000Z.dump')->andReturn([
            'public.rentals' => ['source' => 3, 'restored' => 3],
            'public.users' => ['source' => 2, 'restored' => 2],
        ]);

        $this->artisan('db:backup:restore', ['version' => 'rentacar-20261119T060000000000Z.dump'])
            ->expectsOutputToContain('los conteos coinciden con el origen actual')
            ->assertSuccessful();
    }

    public function test_restore_fails_when_a_count_differs_or_a_table_is_missing(): void
    {
        foreach ([['source' => 3, 'restored' => 2], ['source' => 3, 'restored' => null], ['source' => null, 'restored' => 0]] as $mismatch) {
            $this->mock(DatabaseBackup::class)->shouldReceive('restore')->once()->andReturn([
                'public.rentals' => $mismatch,
                'public.users' => ['source' => 2, 'restored' => 2],
            ]);

            $this->artisan('db:backup:restore', ['version' => 'rentacar-20261119T060000000000Z.dump'])
                ->expectsOutputToContain('los conteos difieren del origen actual')
                ->assertFailed();
        }
    }
}
