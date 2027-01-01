<?php

use App\Modules\MedicalRecord\Http\Controllers\MedicalRecordController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('rme')->name('rme.')->group(function () {
    Route::get('/', [MedicalRecordController::class, 'index'])
        ->middleware('permission:medical_records.view')
        ->name('index');

    Route::get('/visits/{visit}', [MedicalRecordController::class, 'showVisit'])
        ->middleware('permission:medical_records.view')
        ->name('visits.show');

    Route::post('/visits/{visit}/vitals', [MedicalRecordController::class, 'storeVitals'])
        ->middleware('permission:medical_records.create')
        ->name('vitals.store');

    Route::post('/visits/{visit}/records', [MedicalRecordController::class, 'storeRecord'])
        ->middleware('permission:medical_records.create')
        ->name('records.store');

    Route::put('/records/{medicalRecord}', [MedicalRecordController::class, 'updateRecord'])
        ->middleware('permission:medical_records.create')
        ->name('records.update');

    Route::post('/records/{medicalRecord}/sign', [MedicalRecordController::class, 'sign'])
        ->middleware('permission:medical_records.sign')
        ->name('records.sign');

    Route::post('/records/{medicalRecord}/amend', [MedicalRecordController::class, 'amend'])
        ->middleware('permission:medical_records.amend')
        ->name('records.amend');
});
