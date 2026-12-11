<?php

declare(strict_types=1);

use App\Http\Controllers\Accounts\DeviceVerificationController;
use App\Http\Controllers\Notifications\NotificationInboxController;
use App\Http\Controllers\Notifications\UserNotificationPreferenceController;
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

Route::middleware('auth')
    ->prefix('account/inbox')
    ->name('account.inbox.')
    ->group(function (): void {
        Route::get('/', [NotificationInboxController::class, 'index'])->name('index');
        Route::post('/read-all', [NotificationInboxController::class, 'markAllRead'])->name('read-all');
        Route::post('/{notification}/read', [NotificationInboxController::class, 'markRead'])->name('read');
        Route::delete('/{notification}/read', [NotificationInboxController::class, 'markUnread'])->name('unread');
    });

Route::middleware('auth')
    ->prefix('account/notifications')
    ->name('account.notifications.')
    ->group(function (): void {
        Route::get('/', [UserNotificationPreferenceController::class, 'edit'])->name('edit');
        Route::put('/{type}/{channel}', [UserNotificationPreferenceController::class, 'update'])->name('update');
    });
