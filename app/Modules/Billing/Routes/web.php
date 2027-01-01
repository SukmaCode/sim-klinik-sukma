<?php

use App\Modules\Billing\Http\Controllers\BillingController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('billing')->name('billing.')->group(function () {
    Route::get('/', [BillingController::class, 'index'])
        ->middleware('permission:invoices.view')
        ->name('index');

    Route::post('/visits/{visit}/invoice', [BillingController::class, 'generateInvoice'])
        ->middleware('permission:invoices.create')
        ->name('visits.invoice');

    Route::post('/visits/{visit}/complete', [BillingController::class, 'completeVisit'])
        ->middleware('permission:visits.manage')
        ->name('visits.complete');

    Route::get('/invoices/{invoice}', [BillingController::class, 'showInvoice'])
        ->middleware('permission:invoices.view')
        ->name('invoices.show');

    Route::post('/invoices/{invoice}/payments', [BillingController::class, 'recordPayment'])
        ->middleware('permission:payments.create')
        ->name('invoices.payments.store');

    Route::post('/invoices/{invoice}/void', [BillingController::class, 'voidInvoice'])
        ->middleware('permission:payments.void')
        ->name('invoices.void');

    Route::post('/payments/{payment}/refunds', [BillingController::class, 'processRefund'])
        ->middleware('permission:payments.refund')
        ->name('payments.refunds.store');

    Route::get('/receipts/{receipt}', [BillingController::class, 'showReceipt'])
        ->middleware('permission:invoices.view')
        ->name('receipts.show');

    Route::post('/receipts/{receipt}/reprint', [BillingController::class, 'reprintReceipt'])
        ->middleware('permission:invoices.view')
        ->name('receipts.reprint');
});
