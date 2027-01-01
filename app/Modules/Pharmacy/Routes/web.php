<?php

use App\Modules\Pharmacy\Http\Controllers\InventoryController;
use App\Modules\Pharmacy\Http\Controllers\PharmacyPrescriptionController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('pharmacy')->name('pharmacy.')->group(function () {
    Route::get('/', [PharmacyPrescriptionController::class, 'index'])
        ->middleware('permission:prescriptions.dispense')
        ->name('index');

    Route::post('/prescriptions', [PharmacyPrescriptionController::class, 'storePrescription'])
        ->middleware('permission:prescriptions.create')
        ->name('prescriptions.store');

    Route::post('/prescriptions/{prescription}/dispense', [PharmacyPrescriptionController::class, 'dispense'])
        ->middleware('permission:prescriptions.dispense')
        ->name('prescriptions.dispense');

    Route::get('/inventory', [InventoryController::class, 'index'])
        ->middleware('permission:inventory.view')
        ->name('inventory.index');

    Route::post('/units', [InventoryController::class, 'storeUnit'])
        ->middleware('permission:inventory.receive')
        ->name('units.store');

    Route::post('/medicines', [InventoryController::class, 'storeMedicine'])
        ->middleware('permission:inventory.receive')
        ->name('medicines.store');

    Route::put('/medicines/{medicine}', [InventoryController::class, 'updateMedicine'])
        ->middleware('permission:inventory.receive')
        ->name('medicines.update');

    Route::post('/batches', [InventoryController::class, 'receiveBatch'])
        ->middleware('permission:inventory.receive')
        ->name('batches.store');

    Route::post('/batches/{batch}/adjust', [InventoryController::class, 'adjustStock'])
        ->middleware('permission:inventory.adjust')
        ->name('batches.adjust');
});
