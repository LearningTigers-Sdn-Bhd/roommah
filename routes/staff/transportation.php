<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Reports\BoatBoardController;
use App\Http\Controllers\Reports\BoatManifestController;
use App\Http\Controllers\Transportation\BoatDepartureController;
use App\Http\Controllers\Transportation\BoatSailingController;
use App\Http\Controllers\Transportation\BoatTripController;
use App\Http\Controllers\Transportation\IndependentBoatRunController;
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
        Route::prefix('routes/{transportRoute}/departures')->middleware('transportation:boat')->name('departures.')
            ->group(function (): void {
                Route::get('/', [BoatDepartureController::class, 'index'])->name('index');
                Route::post('/', [BoatDepartureController::class, 'store'])->name('store');
                Route::put('{transportDeparture}', [BoatDepartureController::class, 'update'])->name('update');
            });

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

Route::prefix('p/{property:code}/boats')->name('boats.')
    ->middleware(['auth', 'property.access', 'transportation:boat'])
    ->group(function (): void {
        Route::get('/', [BoatBoardController::class, 'index'])->middleware('can:'.PermissionEnum::ReservationsView->value)->name('index');
        Route::get('manifest', BoatManifestController::class)->middleware('can:'.PermissionEnum::ReservationsView->value)->name('manifest');
        Route::patch('trips/{leg}', BoatTripController::class)->whereNumber('leg')
            ->middleware('can:'.PermissionEnum::ReservationsManage->value)->name('trips.update');
        Route::post('runs', [IndependentBoatRunController::class, 'store'])
            ->middleware('can:'.PermissionEnum::ReservationsManage->value)->name('runs.store');
        Route::put('runs/{run}', [IndependentBoatRunController::class, 'update'])->whereNumber('run')
            ->middleware('can:'.PermissionEnum::ReservationsManage->value)->name('runs.update');
        Route::prefix('departures/{transportDeparture}/sailings/{date}')
            ->where(['date' => '[0-9]{4}-[0-9]{2}-[0-9]{2}'])
            ->middleware('can:'.PermissionEnum::ReservationsManage->value)
            ->group(function (): void {
                Route::post('/', [BoatSailingController::class, 'store'])->name('sailings.store');
                Route::put('{run}', [BoatSailingController::class, 'update'])->whereNumber('run')->name('sailings.update');
                Route::delete('{run?}', [BoatSailingController::class, 'destroy'])->whereNumber('run')->name('sailings.destroy');
            });
    });
