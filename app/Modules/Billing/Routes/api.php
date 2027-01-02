<?php

use App\Modules\Billing\Cloud\Http\Controllers\CloudPaymentApiController;
use App\Modules\Billing\Cloud\Http\Middleware\AuthenticateCloudServiceClient;
use Illuminate\Support\Facades\Route;

Route::prefix('cloud/v1')->name('cloud.v1.')->group(function () {
    Route::get('health', [CloudPaymentApiController::class, 'health'])->name('health');
    Route::post('webhooks/midtrans', [CloudPaymentApiController::class, 'handleMidtransWebhook'])->name('webhooks.midtrans');

    Route::middleware(AuthenticateCloudServiceClient::class.':payments:register')
        ->post('payment-intents', [CloudPaymentApiController::class, 'registerIntent'])
        ->name('payment-intents.register');

    Route::middleware(AuthenticateCloudServiceClient::class.':payments:sync')
        ->get('payment-intents/pending-sync', [CloudPaymentApiController::class, 'pendingSync'])
        ->name('payment-intents.pending-sync');

    Route::middleware(AuthenticateCloudServiceClient::class.':payments:ack')
        ->post('payment-intents/{cloudIntent}/ack', [CloudPaymentApiController::class, 'acknowledge'])
        ->name('payment-intents.ack');
});
