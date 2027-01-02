<?php

use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Modules\Auth\Http\Controllers\MfaSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('settings/password', [PasswordController::class, 'update'])->name('password.update');

    Route::get('settings/mfa', [MfaSettingsController::class, 'edit'])->name('mfa.edit');
    Route::post('settings/mfa/setup', [MfaSettingsController::class, 'beginSetup'])->name('mfa.setup');
    Route::post('settings/mfa/confirm', [MfaSettingsController::class, 'confirm'])->name('mfa.confirm');
    Route::delete('settings/mfa', [MfaSettingsController::class, 'disable'])->name('mfa.disable');
});
