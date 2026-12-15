<?php

declare(strict_types=1);

use App\Http\Controllers\BookingEngine\BookingApiSettingsController;
use App\Http\Controllers\BookingEngine\BookingContentSettingsController;
use App\Http\Controllers\BookingEngine\BookingSiteImageController;
use App\Http\Controllers\BookingEngine\BookingSiteSettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/settings/booking-website')->name('settings.booking-website.')
    ->middleware(['auth', 'property.access', 'booking.engine'])->group(function (): void {
        Route::middleware('can:booking-website.manage')->group(function (): void {
            Route::get('/', [BookingSiteSettingsController::class, 'edit'])->name('general');
            Route::put('/', [BookingSiteSettingsController::class, 'update'])->name('general.update');
            Route::get('content', [BookingContentSettingsController::class, 'edit'])->name('content.edit');
            Route::put('content', [BookingContentSettingsController::class, 'update'])->name('content.update');
            Route::put('rates/{ratePlan}', [BookingContentSettingsController::class, 'rate'])->where('ratePlan', '[0-9]{1,18}')->name('rates.update');
            Route::post('design/images/{slot}', BookingSiteImageController::class)->where('slot', '[a-z0-9-]{1,50}')->name('design.images.store');
        });

        Route::put('publication', [BookingSiteSettingsController::class, 'publication'])
            ->middleware('can:booking-website.publish')->name('publication.update');
        Route::put('payment-mode', [BookingSiteSettingsController::class, 'paymentMode'])
            ->middleware('can:booking-website.payment-mode')->name('payment-mode.update');

        Route::prefix('api')->name('api.')->middleware('can:booking-website.api')->group(function (): void {
            Route::get('/', [BookingApiSettingsController::class, 'edit'])->name('edit');
            Route::post('token', [BookingApiSettingsController::class, 'issue'])->name('token.store');
            Route::delete('token', [BookingApiSettingsController::class, 'revoke'])->name('token.destroy');
            Route::put('return-addresses', [BookingApiSettingsController::class, 'addresses'])->name('return-addresses.update');
        });
    });
