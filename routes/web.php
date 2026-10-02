<?php

use App\Filament\Resources\Employees\EmployeeResource;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReservationRequestController;
use App\Http\Controllers\VehicleCatalogController;
use App\Http\Middleware\EnsureAdministrator;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', [VehicleCatalogController::class, 'index'])->name('home');

Route::get('/login', function () {
    return Inertia::render('Login');
});

Route::get('/solicitud/{vehicle}', [VehicleCatalogController::class, 'requestRental'])->name('rental.request');
Route::post('/solicitud/{vehicle}', [ReservationRequestController::class, 'store'])->middleware(['signed', 'throttle:10,1']);

Route::get('/dashboard/agregar-vehiculo', function () {
    return Inertia::render('AddVehicle');
});

Route::get('/dashboard/registrar-empleado', function () {
    return redirect(EmployeeResource::getUrl('create'));
})->middleware(['auth', EnsureAdministrator::class]);
Route::get('/dashboard/modificar-empleado/{id}', function ($id) {
    abort_unless(User::query()->whereKey($id)->where('role', 'employee')->exists(), 404);

    return redirect(EmployeeResource::getUrl('edit', ['record' => $id]));
})->middleware(['auth', EnsureAdministrator::class]);

Route::get('/dashboard/{id}', function ($id) {
    return Inertia::render('Dashboard', [
        'id' => $id,
    ]);
});

Route::get('/dashboard/editar-vehiculo/{id}', function ($id) {
    return Inertia::render('EditVehicle', [
        'id' => $id,
    ]);
});

/*
Route::get('/dashboard', function () {
    return Inertia::render('Dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');
*/

Route::middleware('auth')->group(function () {
    Route::post('/session/activity', fn () => response()->noContent())->name('session.activity');
    Route::post('/session/idle-logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    })->name('session.idle-logout');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
