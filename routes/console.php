<?php

use App\Services\DatabaseBackup;
use App\Services\VehicleMaintenance;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('maintenances:activate-due', function () {
    $count = app(VehicleMaintenance::class)->activateDue();
    $this->info("Mantenciones iniciadas: {$count}");
})->purpose('Iniciar las mantenciones cuya fecha programada ha llegado');

Artisan::command('maintenances:notify-alerts', function () {
    $count = app(VehicleMaintenance::class)->notifyAlerts();
    $this->info("Avisos de mantención enviados: {$count}");
})->purpose('Notificar al personal sobre las mantenciones próximas y en curso');

Artisan::command('db:backup {--if-due : Ejecutar solo si el último respaldo tiene más de 22 horas}', function (DatabaseBackup $backups) {
    $version = $backups->create((bool) $this->option('if-due'));
    if ($version !== null) {
        $this->info("Respaldo guardado: {$version}");
    }
})->purpose('Crear un respaldo completo y privado de PostgreSQL');

Artisan::command('db:backup:list', function (DatabaseBackup $backups) {
    foreach ($backups->versions() as $version) {
        $this->line($version);
    }
    if ($backups->isOverdue()) {
        $this->error('No hay un respaldo de las últimas 24 horas.');

        return 1;
    }

    return 0;
})->purpose('Listar respaldos y fallar si el último tiene más de 24 horas');

Artisan::command('db:backup:restore {version : Archivo mostrado por db:backup:list}', function (DatabaseBackup $backups) {
    $comparison = $backups->restore($this->argument('version'));
    $this->table(['Tabla', 'Origen', 'Restaurada'], array_map(
        fn (string $table, array $counts): array => [$table, $counts['source'] ?? '—', $counts['restored'] ?? '—'],
        array_keys($comparison),
        $comparison,
    ));
    if (collect($comparison)->contains(fn (array $counts): bool => $counts['source'] !== $counts['restored'])) {
        $this->error('Respaldo restaurado, pero los conteos difieren del origen actual.');

        return 1;
    }
    $this->info('Respaldo restaurado; los conteos coinciden con el origen actual.');

    return 0;
})->purpose('Restaurar un respaldo en la base aislada y comparar conteos por tabla');

Schedule::command('maintenances:activate-due')->everyMinute()->withoutOverlapping();
Schedule::command('maintenances:notify-alerts')->everyMinute()->withoutOverlapping();
Schedule::command('db:backup --if-due')->hourly()->runInBackground();
