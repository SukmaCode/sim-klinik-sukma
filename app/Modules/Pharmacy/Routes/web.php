<?php

use App\Modules\Pharmacy\Http\Controllers\InventoryController;
use App\Modules\Pharmacy\Http\Controllers\PharmacyPrescriptionController;
use App\Modules\Pharmacy\Http\Controllers\ProcurementController;
use App\Modules\Pharmacy\Http\Controllers\StockOpnameController;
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

    Route::post('/dispensings/{dispensing}/cancel', [PharmacyPrescriptionController::class, 'cancelDispensing'])
        ->middleware('permission:prescriptions.dispense')
        ->name('dispensings.cancel');

    Route::get('/procurement', [ProcurementController::class, 'index'])
        ->middleware('permission:inventory.view')
        ->name('procurement.index');

    Route::post('/suppliers', [ProcurementController::class, 'storeSupplier'])
        ->middleware('permission:inventory.receive')
        ->name('suppliers.store');

    Route::post('/purchase-orders', [ProcurementController::class, 'storePurchaseOrder'])
        ->middleware('permission:inventory.receive')
        ->name('po.store');

    Route::post('/goods-receipts', [ProcurementController::class, 'storeGoodsReceipt'])
        ->middleware('permission:inventory.receive')
        ->name('gr.store');

    Route::get('/opnames', [StockOpnameController::class, 'index'])
        ->middleware('permission:inventory.view|inventory.stock_opname')
        ->name('opnames.index');

    Route::post('/opnames', [StockOpnameController::class, 'store'])
        ->middleware('permission:inventory.stock_opname')
        ->name('opnames.store');

    Route::post('/opnames/{stockOpname}/counts', [StockOpnameController::class, 'submitCounts'])
        ->middleware('permission:inventory.stock_opname')
        ->name('opnames.counts');

    Route::post('/opnames/{stockOpname}/approve', [StockOpnameController::class, 'approve'])
        ->middleware('permission:inventory.stock_opname')
        ->name('opnames.approve');
});
