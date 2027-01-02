<?php

use App\Modules\Billing\Http\Controllers\BillingController;
use App\Modules\Billing\Http\Controllers\CashierShiftController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('billing')->name('billing.')->group(function () {
    Route::get('/', [BillingController::class, 'index'])
        ->middleware('permission:invoices.view')
        ->name('index');

    Route::get('/shifts', [CashierShiftController::class, 'index'])
        ->middleware('permission:invoices.view|payments.create|reports.financial.view')
        ->name('shifts.index');

    Route::post('/shifts/open', [CashierShiftController::class, 'open'])
        ->middleware('permission:payments.create')
        ->name('shifts.open');

    Route::post('/shifts/{cashierShift}/transactions', [CashierShiftController::class, 'storeTransaction'])
        ->middleware('permission:payments.create')
        ->name('shifts.transactions.store');

    Route::post('/shifts/{cashierShift}/close', [CashierShiftController::class, 'close'])
        ->middleware('permission:payments.create|payments.void')
        ->name('shifts.close');

    Route::post('/shifts/{cashierShift}/review', [CashierShiftController::class, 'review'])
        ->middleware('permission:reports.financial.view|payments.void')
        ->name('shifts.review');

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

    Route::post('/invoices/{invoice}/qris-intents', [BillingController::class, 'createQrisIntent'])
        ->middleware('permission:payments.create')
        ->name('invoices.qris.store');

    Route::post('/qris/sync', [BillingController::class, 'syncQris'])
        ->middleware('permission:payments.create|invoices.view')
        ->name('qris.sync');

    Route::post('/qris-intents/{paymentIntent}/simulate-paid', [BillingController::class, 'simulateQrisPaid'])
        ->middleware('permission:payments.create')
        ->name('qris.simulate-paid');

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
