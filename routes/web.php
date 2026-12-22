<?php

use App\Http\Controllers\Admin\ClientController;
use App\Http\Controllers\Admin\LoginController;
use App\Http\Controllers\Admin\SetupController;
use App\Http\Controllers\Admin\TwoFactorController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\IdentityController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (auth()->check()) {
        return to_route('dashboard');
    }

    return to_route('login');
});

Route::controller(IdentityController::class)->prefix('identity')->name('identity.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/{client}/start', 'start')->name('start');
    Route::get('/{client}/launch', 'launch')->name('launch');
    Route::get('/{client}/callback', 'callback')->name('callback');
});

Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('signed')->controller(SetupController::class)->group(function () {
        Route::get('/setup/{admin}', 'show')->name('setup');
        Route::post('/setup/{admin}', 'store');
    });

    Route::controller(LoginController::class)->group(function () {
        Route::get('/login', 'show')->name('login');
        Route::post('/login', 'store');
        Route::post('/logout', 'destroy')->name('logout');
    });

    Route::controller(TwoFactorController::class)->group(function () {
        Route::get('/two-factor', 'show')->name('two-factor');
        Route::post('/two-factor', 'store');
    });

    Route::middleware('auth:admin')->group(function () {
        Route::redirect('/', '/admin/clients');
        Route::resource('clients', ClientController::class)->except('show');
    });
});

Route::middleware('guest')->controller(AuthController::class)->group(function () {
    Route::get('/login', 'loginPage')->name('login');
    Route::get('/{auth_target}/redirect', 'redirect')->name('redirect');
    Route::get('/{auth_target}/callback', 'callback')->name('callback');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('dashboard', [DashboardController::class, 'dashboard'])->name('dashboard');
});
