<?php

use App\Modules\Auth\Http\Controllers\LoginController;
use App\Modules\Auth\Http\Controllers\MfaChallengeController;
use App\Modules\Auth\Http\Controllers\UserManagementController;
use App\Modules\Auth\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store']);
    Route::get('login/mfa', [MfaChallengeController::class, 'show'])->name('login.mfa.show');
    Route::post('login/mfa', [MfaChallengeController::class, 'verify'])->name('login.mfa.verify');
    Route::post('login/mfa/cancel', [MfaChallengeController::class, 'cancel'])->name('login.mfa.cancel');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('dashboard', [WorkspaceController::class, 'index'])->name('dashboard');

    Route::middleware('permission:users.manage')->prefix('users')->name('auth.users.')->group(function () {
        Route::get('/', [UserManagementController::class, 'index'])->name('index');
        Route::post('/', [UserManagementController::class, 'store'])->name('store');
        Route::put('/{user}', [UserManagementController::class, 'update'])->name('update');
        Route::patch('/{user}/status', [UserManagementController::class, 'updateStatus'])->name('status');
        Route::post('/{user}/reset-mfa', [UserManagementController::class, 'resetMfa'])->name('reset-mfa');
    });
});
