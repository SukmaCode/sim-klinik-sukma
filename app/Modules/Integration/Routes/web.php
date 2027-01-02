<?php

use App\Modules\Integration\Http\Controllers\IntegrationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:system.settings.manage'])
    ->prefix('integrations')
    ->name('integrations.')
    ->group(function () {
        Route::get('/', [IntegrationController::class, 'index'])->name('index');
        Route::put('/{provider}', [IntegrationController::class, 'saveConfig'])->name('save');
        Route::post('/{integrationConfig}/test', [IntegrationController::class, 'testConnection'])->name('test');
        Route::post('/outbox/dispatch', [IntegrationController::class, 'dispatchOutbox'])->name('outbox.dispatch');
        Route::post('/outbox/{outboxEvent}/retry', [IntegrationController::class, 'retryOutbox'])->name('outbox.retry');
    });
