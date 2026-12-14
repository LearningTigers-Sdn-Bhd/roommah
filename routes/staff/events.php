<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Events\EventBookingController;
use App\Http\Controllers\Events\EventController;
use App\Http\Controllers\Events\EventStatusController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/events')->name('events.')
    ->middleware(['auth', 'property.access', 'facilities', 'can:'.PermissionEnum::EventsView->value])
    ->scopeBindings()->group(function (): void {
        $manage = 'can:'.PermissionEnum::EventsManage->value;

        Route::get('/', [EventController::class, 'index'])->name('index');
        Route::get('new', [EventController::class, 'create'])->middleware($manage)->name('create');
        Route::post('/', [EventController::class, 'store'])->middleware($manage)->name('store');

        Route::prefix('{event}')->group(function () use ($manage): void {
            Route::get('/', [EventController::class, 'show'])->name('show');
            Route::get('bookings', [EventBookingController::class, 'bookings'])->name('bookings');
            Route::get('booking-summary', [EventBookingController::class, 'summary'])->name('booking-summary');
            Route::put('/', [EventController::class, 'update'])->middleware($manage)->name('update');
            Route::post('confirm', [EventStatusController::class, 'confirm'])->middleware($manage)->name('confirm');
            Route::post('cancel', [EventStatusController::class, 'cancel'])->middleware($manage)->name('cancel');
        });
    });
