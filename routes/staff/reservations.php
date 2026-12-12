<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Reservations\BookingFormController;
use App\Http\Controllers\Reservations\BookingQuoteController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/reservations')
    ->name('reservations.')
    ->middleware(['auth', 'property.access'])
    ->group(function (): void {
        Route::middleware('can:'.PermissionEnum::ReservationsManage->value)->group(function (): void {
            Route::get('new', [BookingFormController::class, 'create'])->name('new');
            Route::post('/', [BookingFormController::class, 'store'])->name('store');
            Route::post('quote', [BookingQuoteController::class, 'quote'])->name('quote');
            Route::get('free-units', [BookingQuoteController::class, 'freeUnits'])->name('free-units');
            Route::get('day-use-offers', [BookingQuoteController::class, 'dayUseOffers'])->name('day-use-offers');
        });
    });
