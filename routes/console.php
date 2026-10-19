<?php

use App\Services\ReservationRequestExpiration;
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

Artisan::command('reservation-requests:expire', function () {
    $count = app(ReservationRequestExpiration::class)->expireDue();
    $this->info("Solicitudes rechazadas por vencimiento: {$count}");
})->purpose('Rechazar solicitudes que superaron el plazo de respuesta');

Schedule::command('maintenances:activate-due')->everyMinute()->withoutOverlapping();
Schedule::command('reservation-requests:expire')->everyMinute()->withoutOverlapping(5);
