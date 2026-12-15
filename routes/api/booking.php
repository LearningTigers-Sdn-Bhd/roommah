<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Booking\ContentController;
use App\Http\Controllers\Api\Booking\HoldController;
use App\Http\Controllers\Api\Booking\ManageBookingController;
use App\Http\Controllers\Api\Booking\StayController;
use Illuminate\Support\Facades\Route;

/*
 * The booking engine API. A route names its ability, and the reach check finds the property in the path. Every write is
 * idempotent and answers 409 when an `Idempotency-Key` is reused with another body. See docs/29-booking-engine/02-api.md.
 */
Route::prefix('booking/v1')->name('api.booking.v1.')->group(function (): void {
    Route::get('properties', [ContentController::class, 'properties'])
        ->middleware(['api.token:booking:listing', 'throttle:api-token'])
        ->name('properties.index');

    Route::post('search', [StayController::class, 'search'])
        ->middleware(['api.token:booking:search', 'throttle:api-token'])
        ->name('search');

    Route::get('sites/{slug}', [ContentController::class, 'site'])
        ->middleware(['api.token:booking:site', 'throttle:api-token', 'api.booking.reach'])
        ->name('sites.show');

    Route::middleware(['api.token:booking:content', 'throttle:api-token', 'api.booking.reach'])->prefix('properties/{code}')->group(function (): void {
        Route::get('/', [ContentController::class, 'property'])->name('properties.show');
        Route::get('room-types', [ContentController::class, 'roomTypes'])->name('properties.room-types');
        Route::get('calendar', [StayController::class, 'calendar'])->name('properties.calendar');
        Route::post('offers', [StayController::class, 'offers'])->name('properties.offers');
        Route::post('pricing', [StayController::class, 'pricing'])->name('properties.pricing');
    });

    Route::post('properties/{code}/holds', [HoldController::class, 'store'])
        ->middleware(['api.token:booking:checkout', 'throttle:api-token', 'throttle:api-booking-holds', 'api.booking.reach', 'api.idempotent'])
        ->name('holds.store');

    Route::middleware(['api.token:booking:checkout', 'throttle:api-token'])->prefix('holds/{token}')->group(function (): void {
        Route::get('/', [HoldController::class, 'show'])->name('holds.show');
        Route::delete('/', [HoldController::class, 'destroy'])->name('holds.destroy');
        Route::post('payment', [HoldController::class, 'payment'])->middleware('api.idempotent')->name('holds.payment');
    });

    // Only `BookingLookupLockout` limits this route. Guests share one microsite token, so `api-token` would let one guest
    // use up the limit of the property's whole site.
    Route::post('properties/{code}/bookings/find', [ManageBookingController::class, 'find'])
        ->middleware(['api.token:booking:checkout', 'throttle:api-token', 'api.booking.reach'])
        ->name('bookings.find');

    Route::middleware(['api.token:booking:checkout', 'throttle:api-token'])->prefix('bookings/{token}')->group(function (): void {
        Route::get('/', [ManageBookingController::class, 'show'])->name('bookings.show');
        Route::get('cancellation', [ManageBookingController::class, 'cancellation'])->name('bookings.cancellation');
        Route::post('cancellation', [ManageBookingController::class, 'cancel'])->middleware('api.idempotent')->name('bookings.cancel');
    });
});
