<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\ProviderAvailabilityController;
use App\Http\Controllers\Api\ProviderController;
use App\Http\Controllers\Api\ProviderScheduleController;
use App\Http\Controllers\Api\ServiceController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->name('auth.')->group(function (): void {
    Route::post('login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('me', [AuthController::class, 'me'])->name('me');
    });
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::apiResource('providers', ProviderController::class);
    Route::get('providers/{provider}/schedules', [ProviderScheduleController::class, 'index'])
        ->name('providers.schedules.index');
    Route::put('providers/{provider}/schedules', [ProviderScheduleController::class, 'update'])
        ->name('providers.schedules.update');
    Route::get('providers/{provider}/availability', ProviderAvailabilityController::class)
        ->name('providers.availability');
    Route::apiResource('services', ServiceController::class);
    Route::apiResource('clients', ClientController::class);

    Route::apiResource('appointments', AppointmentController::class)->only(['index', 'store', 'show']);
    Route::patch('appointments/{appointment}/status', [AppointmentController::class, 'updateStatus'])
        ->name('appointments.status.update');
    Route::patch('appointments/{appointment}/reschedule', [AppointmentController::class, 'reschedule'])
        ->name('appointments.reschedule');
});
