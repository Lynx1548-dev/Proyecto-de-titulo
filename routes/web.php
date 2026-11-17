<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReservationRequestController;
use App\Http\Controllers\VehicleCatalogController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', [VehicleCatalogController::class, 'home'])->name('home');
Route::get('/vehiculos', [VehicleCatalogController::class, 'index'])->name('vehicles');
Route::inertia('/ayuda', 'Help')->name('help');

Route::get('/solicitud/{vehicle}', [VehicleCatalogController::class, 'requestRental'])->name('rental.request');
Route::post('/solicitud/{vehicle}', [ReservationRequestController::class, 'store'])->middleware('throttle:10,1');

Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::post('/session/activity', fn () => response()->noContent())->name('session.activity');
    Route::post('/session/idle-logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    })->name('session.idle-logout');
    Route::get('/profile', fn () => redirect()->route('filament.admin.auth.profile'))->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
