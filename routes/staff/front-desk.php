<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\FrontDesk\GroupCheckOutController;
use App\Http\Controllers\FrontDesk\UnitAssignmentController;
use App\Http\Controllers\FrontDesk\UnitCancellationController;
use App\Http\Controllers\FrontDesk\UnitCheckInController;
use App\Http\Controllers\FrontDesk\UnitCheckOutController;
use App\Http\Controllers\FrontDesk\UnitStayChangeController;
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

                Route::middleware('can:'.PermissionEnum::FrontDeskCheckOut->value)->group(function (): void {
                    Route::get('check-out', [GroupCheckOutController::class, 'show'])->name('check-out');
                    Route::post('check-out/preview', [GroupCheckOutController::class, 'preview'])->name('check-out.preview');
                    Route::post('check-out', [GroupCheckOutController::class, 'store'])->name('check-out.store');
                });

                Route::get('check-out/receipts', [GroupCheckOutController::class, 'receipts'])
                    ->middleware('can:'.PermissionEnum::PaymentRecord->value)
                    ->name('check-out.receipts');

                Route::middleware('can:'.PermissionEnum::ReservationsManage->value)->group(function (): void {
                    Route::put('dates', [UnitStayChangeController::class, 'changeGroupDates'])->name('dates');
                    Route::post('cancel', [UnitCancellationController::class, 'cancelAll'])->name('cancel');
                });

                Route::prefix('units/{unit}')->name('units.')->group(function (): void {
                    Route::middleware('can:'.PermissionEnum::ReservationsManage->value)->group(function (): void {
                        Route::post('assign', [UnitAssignmentController::class, 'assign'])->name('assign');
                        Route::post('auto-assign', [UnitAssignmentController::class, 'autoAssign'])->name('auto-assign');
                        Route::post('dates/preview', [UnitStayChangeController::class, 'datesPreview'])->name('dates-preview');
                        Route::put('dates', [UnitStayChangeController::class, 'changeDates'])->name('dates');
                        Route::post('move', [UnitStayChangeController::class, 'move'])->name('move');
                        Route::post('move-stay', [UnitStayChangeController::class, 'moveStay'])->name('move-stay');
                        Route::post('cancel', [UnitCancellationController::class, 'cancel'])->name('cancel');
                        Route::post('no-show', [UnitCancellationController::class, 'noShow'])->name('no-show');
                        Route::post('reinstate', [UnitCancellationController::class, 'reinstate'])->name('reinstate');
                    });

                    Route::middleware('can:'.PermissionEnum::FrontDeskCheckIn->value)->group(function (): void {
                        Route::post('check-in/preview', [UnitCheckInController::class, 'checkInPreview'])->name('check-in-preview');
                        Route::post('check-in', [UnitCheckInController::class, 'checkIn'])->name('check-in');
                    });

                    Route::middleware('can:'.PermissionEnum::FrontDeskUndoCheckIn->value)->group(function (): void {
                        Route::post('undo-check-in/preview', [UnitCheckInController::class, 'undoCheckInPreview'])->name('undo-check-in-preview');
                        Route::post('undo-check-in', [UnitCheckInController::class, 'undoCheckIn'])->name('undo-check-in');
                    });

                    Route::middleware('can:'.PermissionEnum::FrontDeskCheckOut->value)->group(function (): void {
                        Route::post('check-out/preview', [UnitCheckOutController::class, 'checkOutPreview'])->name('check-out-preview');
                        Route::post('check-out', [UnitCheckOutController::class, 'checkOut'])->name('check-out');
                        Route::post('late-check-out', [UnitStayChangeController::class, 'lateCheckOut'])->name('late-check-out');
                        Route::middleware('can:'.PermissionEnum::ReservationsManage->value)->group(function (): void {
                            Route::post('early-check-out', [UnitCheckOutController::class, 'earlyCheckOut'])->name('early-check-out');
                            Route::post('check-out-as-day-use/preview', [UnitCheckOutController::class, 'checkOutAsDayUsePreview'])->name('check-out-as-day-use.preview');
                            Route::post('check-out-as-day-use', [UnitCheckOutController::class, 'checkOutAsDayUse'])->name('check-out-as-day-use');
                        });
                    });

                    Route::middleware('can:'.PermissionEnum::FrontDeskUndoCheckOut->value)->group(function (): void {
                        Route::post('undo-check-out/preview', [UnitCheckOutController::class, 'undoCheckOutPreview'])->name('undo-check-out-preview');
                        Route::post('undo-check-out', [UnitCheckOutController::class, 'undoCheckOut'])->name('undo-check-out');
                    });
                });
            });
    });
