<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\DoorLocks\AdminDoorLocksFeatureController;
use App\Http\Controllers\DoorLocks\DoorLockSettingsController;
use App\Http\Middleware\EnsureDoorLocksAreActive;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}')
    ->middleware(['auth', 'property.access', EnsureDoorLocksAreActive::class, 'can:'.PermissionEnum::SettingsManage->value])
    ->group(function (): void {
        Route::prefix('settings/door-locks')->name('property.settings.door-locks.')
            ->controller(DoorLockSettingsController::class)
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('connect', 'connect')->middleware('throttle:6,1')->name('connect');
                Route::post('sync', 'sync')->name('sync');
                Route::post('test', 'test')->name('test');
                Route::put('enabled', 'enabled')->name('enabled');
                Route::put('locks/{doorLock}/room', 'map')->where('doorLock', '[0-9]{1,18}')->name('map');
            });

        Route::post('reservations/{reservation}/units/{unit}/door-locks/retry', [DoorLockSettingsController::class, 'retry'])
            ->name('reservations.units.door-locks.retry');
    });

Route::post('admin/properties/{property}/door-locks/feature', AdminDoorLocksFeatureController::class)
    ->middleware(['auth', 'can:admin', 'admin.2fa'])
    ->name('admin.properties.door-locks.feature');
