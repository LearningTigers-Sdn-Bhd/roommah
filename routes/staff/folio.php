<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Reservations\ReservationFolioController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/reservations/{reservation}')
    ->name('reservations.')
    ->middleware(['auth', 'property.access'])
    ->scopeBindings()
    ->group(function (): void {
        Route::get('folio', [ReservationFolioController::class, 'show'])
            ->middleware('can:'.PermissionEnum::ReservationsView->value)
            ->name('folio');

        Route::post('units/{unit}/charges', [ReservationFolioController::class, 'storeUnitCharge'])
            ->middleware('can:'.PermissionEnum::FolioPostCharge->value)
            ->name('units.charges.store');

        Route::prefix('folios/{folio}')
            ->name('folios.')
            ->group(function (): void {
                Route::post('charges', [ReservationFolioController::class, 'storeCharge'])
                    ->middleware('can:'.PermissionEnum::FolioPostCharge->value)
                    ->name('charges.store');
                Route::post('lines/{line}/reversal', [ReservationFolioController::class, 'reverse'])
                    ->middleware('can:'.PermissionEnum::FolioReverse->value)
                    ->name('lines.reverse');
                Route::post('discounts/quote', [ReservationFolioController::class, 'quoteDiscount'])
                    ->middleware('can:'.PermissionEnum::FolioDiscount->value)
                    ->name('discounts.quote');
                Route::post('discounts', [ReservationFolioController::class, 'storeDiscount'])
                    ->middleware('can:'.PermissionEnum::FolioDiscount->value)
                    ->name('discounts.store');
                Route::delete('lines/{line}/discount', [ReservationFolioController::class, 'destroyDiscount'])
                    ->middleware('can:'.PermissionEnum::FolioDiscount->value)
                    ->name('discounts.destroy');
            });
    });
