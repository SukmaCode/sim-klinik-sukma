<?php

use App\Modules\Clinic\Http\Controllers\ClinicSettingsController;
use App\Modules\Clinic\Http\Controllers\DoctorScheduleController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('clinic')->name('clinic.')->group(function () {
    Route::get('schedules', [DoctorScheduleController::class, 'index'])->name('schedules.index');

    Route::middleware('permission:system.settings.manage')->group(function () {
        Route::get('settings', [ClinicSettingsController::class, 'index'])->name('settings.index');
        Route::put('profile', [ClinicSettingsController::class, 'updateProfile'])->name('profile.update');

        Route::post('services', [ClinicSettingsController::class, 'storeService'])->name('services.store');
        Route::put('services/{service}', [ClinicSettingsController::class, 'updateService'])->name('services.update');

        Route::post('practitioners', [ClinicSettingsController::class, 'storePractitioner'])->name('practitioners.store');
        Route::put('practitioners/{practitioner}', [ClinicSettingsController::class, 'updatePractitioner'])->name('practitioners.update');

        Route::post('health-check', [ClinicSettingsController::class, 'runHealthCheck'])->name('health.run');

        Route::post('schedules', [DoctorScheduleController::class, 'store'])->name('schedules.store');
        Route::put('schedules/{schedule}', [DoctorScheduleController::class, 'update'])->name('schedules.update');
        Route::delete('schedules/{schedule}', [DoctorScheduleController::class, 'destroy'])->name('schedules.destroy');

        Route::post('schedule-exceptions', [DoctorScheduleController::class, 'storeException'])->name('schedule-exceptions.store');
        Route::delete('schedule-exceptions/{exception}', [DoctorScheduleController::class, 'destroyException'])->name('schedule-exceptions.destroy');
    });
});
