<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\GuestRequests\GuestRequestController;
use App\Http\Controllers\GuestRequests\GuestRequestMetricsController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/guest-requests')
    ->name('guest-requests.')
    ->middleware(['auth', 'property.access'])
    ->group(function (): void {
        Route::middleware('can:'.PermissionEnum::GuestRequestsView->value)->group(function (): void {
            Route::get('/', [GuestRequestController::class, 'index'])->name('index');
            Route::get('/metrics', [GuestRequestMetricsController::class, 'metrics'])->name('metrics');
            Route::get('/{guestRequest}', [GuestRequestController::class, 'show'])->name('show');
        });

        Route::middleware('can:'.PermissionEnum::GuestRequestsManage->value)->group(function (): void {
            Route::post('/', [GuestRequestController::class, 'store'])->name('store');
            Route::put('/{guestRequest}/assign', [GuestRequestController::class, 'assign'])->name('assign');
            Route::post('/{guestRequest}/cancel', [GuestRequestController::class, 'cancel'])->name('cancel');
            Route::post('/{guestRequest}/reopen', [GuestRequestMetricsController::class, 'reopen'])->name('reopen');
        });

        Route::middleware('can:'.PermissionEnum::GuestRequestsResolve->value)->group(function (): void {
            Route::post('/{guestRequest}/start', [GuestRequestController::class, 'start'])->name('start');
            Route::post('/{guestRequest}/resolve', [GuestRequestController::class, 'resolve'])->name('resolve');
        });
    });

Route::prefix('p/{property:code}/reservations/{reservation}')
    ->name('reservations.guest-requests.')
    ->middleware(['auth', 'property.access', 'can:'.PermissionEnum::GuestRequestsView->value])
    ->scopeBindings()
    ->group(function (): void {
        Route::get('/guest-requests', [GuestRequestMetricsController::class, 'forReservation'])->name('index');
    });
