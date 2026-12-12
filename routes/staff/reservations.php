<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Reservations\BookingFormController;
use App\Http\Controllers\Reservations\BookingQuoteController;
use App\Http\Controllers\Reservations\ReservationExportController;
use App\Http\Controllers\Reservations\ReservationListController;
use App\Http\Controllers\Reservations\ReservationPageController;
use App\Http\Controllers\Reservations\ReservationViewController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/reservations')
    ->name('reservations.')
    ->middleware(['auth', 'property.access'])
    ->group(function (): void {
        Route::middleware('can:'.PermissionEnum::ReservationsView->value)->group(function (): void {
            Route::get('/', [ReservationListController::class, 'index'])->name('index');
            Route::get('export', [ReservationExportController::class, 'csv'])->name('export');
        });

        Route::middleware('can:'.PermissionEnum::SettingsManage->value)
            ->prefix('views')
            ->name('views.')
            ->group(function (): void {
                Route::post('/', [ReservationViewController::class, 'store'])->name('store');
                Route::scopeBindings()->group(function (): void {
                    Route::put('{reservationView}', [ReservationViewController::class, 'update'])->name('update');
                    Route::delete('{reservationView}', [ReservationViewController::class, 'destroy'])->name('destroy');
                });
            });

        Route::middleware('can:'.PermissionEnum::ReservationsManage->value)->group(function (): void {
            Route::get('new', [BookingFormController::class, 'create'])->name('new');
            Route::post('/', [BookingFormController::class, 'store'])->name('store');
            Route::post('quote', [BookingQuoteController::class, 'quote'])->name('quote');
            Route::get('free-units', [BookingQuoteController::class, 'freeUnits'])->name('free-units');
            Route::get('day-use-offers', [BookingQuoteController::class, 'dayUseOffers'])->name('day-use-offers');
        });

        Route::scopeBindings()
            ->prefix('{reservation}')
            ->group(function (): void {
                Route::get('/', [ReservationPageController::class, 'show'])
                    ->middleware('can:'.PermissionEnum::ReservationsView->value)
                    ->name('show');
            });
    });
