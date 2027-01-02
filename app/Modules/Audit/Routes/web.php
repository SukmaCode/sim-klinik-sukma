<?php

use App\Modules\Audit\Http\Controllers\AuditLogController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('audit')->name('audit.')->group(function () {
    Route::get('/', [AuditLogController::class, 'index'])
        ->middleware('permission:audit.view')
        ->name('index');
});
