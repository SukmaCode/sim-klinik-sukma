<?php

use App\Modules\Patient\Http\Controllers\PatientController;
use App\Modules\Patient\Http\Controllers\PatientDocumentController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('patients')->name('patients.')->group(function () {
    Route::middleware('permission:patients.view')->group(function () {
        Route::get('/', [PatientController::class, 'index'])->name('index');
        Route::get('/duplicates', [PatientController::class, 'duplicates'])->name('duplicates');
        Route::get('/{patient}', [PatientController::class, 'show'])->name('show');
        Route::get('/{patient}/documents/{document}/download', [PatientDocumentController::class, 'download'])->name('documents.download');
    });

    Route::post('/', [PatientController::class, 'store'])
        ->middleware('permission:patients.create')
        ->name('store');

    Route::middleware('permission:patients.update')->group(function () {
        Route::put('/{patient}', [PatientController::class, 'update'])->name('update');
        Route::post('/{patient}/contacts', [PatientController::class, 'storeContact'])->name('contacts.store');
        Route::delete('/{patient}/contacts/{contact}', [PatientController::class, 'destroyContact'])->name('contacts.destroy');
        Route::post('/{patient}/allergies', [PatientController::class, 'storeAllergy'])->name('allergies.store');
        Route::patch('/{patient}/allergies/{allergy}/toggle', [PatientController::class, 'toggleAllergy'])->name('allergies.toggle');
        Route::post('/{patient}/documents', [PatientDocumentController::class, 'store'])->name('documents.store');
        Route::delete('/{patient}/documents/{document}', [PatientDocumentController::class, 'destroy'])->name('documents.destroy');
    });

    Route::post('/{patient}/merge', [PatientController::class, 'merge'])
        ->middleware('permission:patients.merge')
        ->name('merge');
});
