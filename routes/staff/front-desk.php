<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\FrontDesk\UnitAssignmentController;
use App\Http\Controllers\FrontDesk\UnitCheckInController;
use App\Http\Controllers\FrontDesk\WalkInController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/reservations')
    ->name('reservations.')
    ->middleware(['auth', 'property.access'])
    ->group(function (): void {
        Route::middleware('can:'.PermissionEnum::ReservationsManage->value)->group(function (): void {
            Route::post('walk-in/payment', [WalkInController::class, 'payment'])
                ->middleware('can:'.PermissionEnum::PaymentRecord->value)
                ->name('walk-in-payment');
            Route::post('walk-in', [WalkInController::class, 'store'])
                ->middleware('can:'.PermissionEnum::FrontDeskCheckIn->value)
                ->name('store-walk-in');
        });

        Route::scopeBindings()
            ->prefix('{reservation}')
            ->middleware('can:'.PermissionEnum::ReservationsView->value)
            ->group(function (): void {
                Route::middleware('can:'.PermissionEnum::FrontDeskCheckIn->value)->group(function (): void {
                    Route::post('check-in-all/preview', [UnitCheckInController::class, 'checkInAllPreview'])->name('check-in-all-preview');
                    Route::post('check-in-all', [UnitCheckInController::class, 'checkInAll'])->name('check-in-all');
                });

                Route::prefix('units/{unit}')->name('units.')->group(function (): void {
                    Route::middleware('can:'.PermissionEnum::ReservationsManage->value)->group(function (): void {
                        Route::post('assign', [UnitAssignmentController::class, 'assign'])->name('assign');
                        Route::post('auto-assign', [UnitAssignmentController::class, 'autoAssign'])->name('auto-assign');
                    });

                    Route::middleware('can:'.PermissionEnum::FrontDeskCheckIn->value)->group(function (): void {
                        Route::post('check-in/preview', [UnitCheckInController::class, 'checkInPreview'])->name('check-in-preview');
                        Route::post('check-in', [UnitCheckInController::class, 'checkIn'])->name('check-in');
                    });

                    Route::middleware('can:'.PermissionEnum::FrontDeskUndoCheckIn->value)->group(function (): void {
                        Route::post('undo-check-in/preview', [UnitCheckInController::class, 'undoCheckInPreview'])->name('undo-check-in-preview');
                        Route::post('undo-check-in', [UnitCheckInController::class, 'undoCheckIn'])->name('undo-check-in');
                    });
                });
            });
    });
