<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Home');
});

Route::get('/login', function () {
    return Inertia::render('Login');
});

Route::get('/solicitud/{id}', function ($id) {
    return Inertia::render('RequestRental', [
        'id' => $id,
    ]);
});

Route::get('/dashboard/agregar-vehiculo', function () {
    return Inertia::render('AddVehicle');
});

Route::get('/dashboard/registrar-empleado', function () {
    return Inertia::render('Register');
});
Route::get('/dashboard/modificar-empleado/{id}', function ($id) {
    return Inertia::render('ModifyStaff', [
        'id' => $id,
    ]);
});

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
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
