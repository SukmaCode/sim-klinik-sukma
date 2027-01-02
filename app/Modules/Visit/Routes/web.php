<?php

use App\Modules\Visit\Http\Controllers\QueueActionController;
use App\Modules\Visit\Http\Controllers\VisitQueueController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::prefix('visits')->name('visits.')->group(function () {
        Route::get('/', [VisitQueueController::class, 'index'])
            ->middleware('permission:visits.view')
            ->name('index');

        Route::get('/display', [VisitQueueController::class, 'display'])
            ->middleware('permission:visits.view')
            ->name('display');

        Route::post('/', [VisitQueueController::class, 'store'])
            ->middleware('permission:visits.create')
            ->name('store');

        Route::get('/{visit}', [VisitQueueController::class, 'show'])
            ->middleware('permission:visits.view')
            ->name('show');

        Route::post('/{visit}/cancel', [VisitQueueController::class, 'cancel'])
            ->middleware('permission:visits.manage')
            ->name('cancel');
    });

    Route::post('queues/{queueEntry}/action', [QueueActionController::class, 'action'])
        ->middleware('permission:queues.call')
        ->name('queues.action');
});
