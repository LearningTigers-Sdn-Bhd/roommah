<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Owners\OwnerSettingsController;
use App\Http\Controllers\Owners\RoomOwnershipController;
use App\Http\Controllers\Owners\UnitOwnerBankController;
use App\Http\Controllers\Owners\UnitOwnerController;
use App\Http\Controllers\Owners\UnitOwnerLoginController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/settings/unit-owners')
    ->name('settings.unit-owners.')
    ->middleware(['auth', 'property.access', 'property.live', 'unit-owners', 'can:'.PermissionEnum::SettingsManage->value])
    ->scopeBindings()
    ->group(function (): void {
        Route::get('/', [UnitOwnerController::class, 'index'])->name('index');
        Route::post('/', [UnitOwnerController::class, 'store'])->name('store');

        Route::get('configuration', [OwnerSettingsController::class, 'show'])->name('configuration');
        Route::put('configuration', [OwnerSettingsController::class, 'update'])->name('configuration.update');
        Route::put('configuration/sources/{bookingSource}', [OwnerSettingsController::class, 'commission'])
            ->where('bookingSource', '[0-9]{1,18}')
            ->name('configuration.commission');

        Route::put('{unitOwner}', [UnitOwnerController::class, 'update'])->name('update');
        Route::delete('{unitOwner}', [UnitOwnerController::class, 'destroy'])->name('destroy');
        Route::put('{unitOwner}/bank', [UnitOwnerBankController::class, 'update'])->name('bank.update');
        Route::post('{unitOwner}/login/resend', [UnitOwnerLoginController::class, 'resend'])
            ->middleware('throttle:20,1')
            ->name('login.resend');
        Route::post('{unitOwner}/units', [RoomOwnershipController::class, 'store'])->name('units.store');
        Route::post('{unitOwner}/units/{contract}/end', [RoomOwnershipController::class, 'end'])->name('units.end');
        Route::put('{unitOwner}/units/{contract}/share', [RoomOwnershipController::class, 'share'])->name('units.share');
    });
