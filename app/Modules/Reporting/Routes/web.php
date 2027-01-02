<?php

use App\Modules\Reporting\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('reports')->name('reports.')->group(function () {
    Route::get('/', [ReportController::class, 'index'])
        ->middleware('permission:reports.financial.view')
        ->name('index');

    Route::get('/export', [ReportController::class, 'exportCsv'])
        ->middleware('permission:reports.financial.view')
        ->name('export');
});
