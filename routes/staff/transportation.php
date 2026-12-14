<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Transportation\ReservationTransportController;
use App\Http\Controllers\Transportation\TransportCrewController;
use App\Http\Controllers\Transportation\TransportFareController;
use App\Http\Controllers\Transportation\TransportRouteController;
use App\Http\Controllers\Transportation\TransportVehicleController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/settings/transportation')
    ->name('settings.transportation.')
    ->middleware(['auth', 'property.access', 'transportation', 'can:'.PermissionEnum::SettingsManage->value])
    ->scopeBindings()
    ->group(function (): void {
        Route::get('routes', [TransportRouteController::class, 'index'])->name('routes.index');
        Route::post('routes', [TransportRouteController::class, 'store'])->name('routes.store');
        Route::get('routes/{transportRoute}', [TransportRouteController::class, 'show'])->name('routes.show');
        Route::put('routes/{transportRoute}', [TransportRouteController::class, 'update'])->name('routes.update');
        Route::put('routes/{transportRoute}/available', [TransportRouteController::class, 'available'])->name('routes.available');
        Route::delete('routes/{transportRoute}', [TransportRouteController::class, 'destroy'])->name('routes.destroy');

        Route::get('fares', [TransportFareController::class, 'index'])->name('fares.index');
        Route::post('fares', [TransportFareController::class, 'store'])->name('fares.store');
        Route::put('fares/{chargeItem}', [TransportFareController::class, 'update'])->name('fares.update');

        Route::get('vehicles', [TransportVehicleController::class, 'index'])->name('vehicles.index');
        Route::post('vehicles', [TransportVehicleController::class, 'store'])->name('vehicles.store');
        Route::put('vehicles/{transportVehicle}', [TransportVehicleController::class, 'update'])->name('vehicles.update');

        Route::get('crew', [TransportCrewController::class, 'index'])->name('crew.index');
        Route::post('crew', [TransportCrewController::class, 'store'])->name('crew.store');
        Route::put('crew/{transportCrewMember}', [TransportCrewController::class, 'update'])->name('crew.update');
        Route::delete('crew/{transportCrewMember}', [TransportCrewController::class, 'destroy'])->name('crew.destroy');
    });

Route::prefix('p/{property:code}/reservations/{reservation}')
    ->name('reservations.')
    ->middleware(['auth', 'property.access', 'transportation'])
    ->scopeBindings()
    ->group(function (): void {
        Route::get('transport', [ReservationTransportController::class, 'show'])
            ->middleware('can:'.PermissionEnum::ReservationsView->value)
            ->name('transport');
        Route::put('units/{unit}/transport/{mode}/{direction}', [ReservationTransportController::class, 'set'])
            ->middleware('can:'.PermissionEnum::ReservationsManage->value)
            ->whereIn('mode', ['boat', 'road'])->whereIn('direction', ['in', 'out'])
            ->name('units.transport.set');
        Route::delete('units/{unit}/transport/{mode}/{direction}', [ReservationTransportController::class, 'clear'])
            ->middleware('can:'.PermissionEnum::ReservationsManage->value)
            ->whereIn('mode', ['boat', 'road'])->whereIn('direction', ['in', 'out'])
            ->name('units.transport.clear');
    });
