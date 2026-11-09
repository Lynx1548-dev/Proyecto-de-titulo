<?php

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

Schedule::command('maintenances:activate-due')->everyMinute()->withoutOverlapping();
Schedule::command('maintenances:notify-alerts')->everyMinute()->withoutOverlapping();
