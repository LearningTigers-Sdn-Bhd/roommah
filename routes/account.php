<?php

declare(strict_types=1);

use App\Http\Controllers\Accounts\DeviceVerificationController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login/verify-device', [DeviceVerificationController::class, 'show'])
        ->name('login.otp.show');

    Route::post('/login/verify-device', [DeviceVerificationController::class, 'store'])
        ->middleware('throttle:login-otp')
        ->name('login.otp.store');

    Route::post('/login/verify-device/resend', [DeviceVerificationController::class, 'resend'])
        ->middleware('throttle:login-otp')
        ->name('login.otp.resend');
});
