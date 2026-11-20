<?php

namespace App\Providers;

use App\Models\Brand;
use App\Models\Customer;
use App\Models\CustomerObservation;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\ReservationRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleModel;
use App\Models\VehicleVersion;
use App\Observers\ActivityObserver;
use App\Services\ActivityRecorder;
use App\Services\SessionRevoker;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        foreach ([User::class, Customer::class, CustomerObservation::class, Vehicle::class, ReservationRequest::class, Rental::class, Maintenance::class,
            Brand::class, VehicleCategory::class, VehicleModel::class, VehicleVersion::class] as $model) {
            $model::observe(ActivityObserver::class);
        }

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                app(ActivityRecorder::class)->record('login.succeeded', $event->user, $event->user->id);
            }
        });
        Event::listen(Failed::class, function (Failed $event): void {
            app(ActivityRecorder::class)->record('login.failed', $event->user instanceof User ? $event->user : null, null);
        });
        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->user instanceof User) {
                app(ActivityRecorder::class)->record('logout', $event->user, $event->user->id);
            }
        });

        Event::listen(PasswordReset::class, function (PasswordReset $event): void {
            app(SessionRevoker::class)->revoke($event->user);
        });
    }
}
