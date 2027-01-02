<?php

use App\Modules\Laboratory\Http\Controllers\LabMasterController;
use App\Modules\Laboratory\Http\Controllers\LabOrderController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('lab')->name('lab.')->group(function () {
    Route::get('/', [LabOrderController::class, 'index'])
        ->middleware('permission:lab_orders.view')
        ->name('index');

    Route::post('/orders', [LabOrderController::class, 'storeOrder'])
        ->middleware('permission:lab_orders.create')
        ->name('orders.store');

    Route::post('/orders/{labOrder}/samples', [LabOrderController::class, 'recordSample'])
        ->middleware('permission:lab_results.enter')
        ->name('orders.samples.store');

    Route::post('/orders/{labOrder}/cancel', [LabOrderController::class, 'cancelOrder'])
        ->middleware('permission:lab_orders.create|lab_results.validate')
        ->name('orders.cancel');

    Route::post('/items/{labOrderItem}/result', [LabOrderController::class, 'saveResult'])
        ->middleware('permission:lab_results.enter')
        ->name('items.result.save');

    Route::post('/results/{labResult}/validate', [LabOrderController::class, 'validateResult'])
        ->middleware('permission:lab_results.validate')
        ->name('results.validate');

    Route::post('/results/{labResult}/correct', [LabOrderController::class, 'correctResult'])
        ->middleware('permission:lab_results.validate')
        ->name('results.correct');

    Route::get('/orders/{labOrder}/print', [LabOrderController::class, 'printOrder'])
        ->middleware('permission:lab_orders.view')
        ->name('orders.print');

    Route::get('/tests', [LabMasterController::class, 'index'])
        ->middleware('permission:lab_orders.view|system.settings.manage')
        ->name('tests.index');

    Route::post('/tests', [LabMasterController::class, 'store'])
        ->middleware('permission:lab_results.validate|system.settings.manage')
        ->name('tests.store');

    Route::put('/tests/{labTest}', [LabMasterController::class, 'update'])
        ->middleware('permission:lab_results.validate|system.settings.manage')
        ->name('tests.update');
});
