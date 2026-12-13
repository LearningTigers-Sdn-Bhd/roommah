<?php

declare(strict_types=1);

use App\Http\Controllers\Registration\GuestRegistrationCardController;
use Illuminate\Support\Facades\Route;

Route::prefix('registration-cards')
    ->name('guest.registration-cards.')
    ->middleware('throttle:guest-registration-card')
    ->group(function (): void {
        Route::get('/{token}', [GuestRegistrationCardController::class, 'show'])->name('show');
        Route::post('/{token}/sign', [GuestRegistrationCardController::class, 'sign'])->name('sign');
    });
