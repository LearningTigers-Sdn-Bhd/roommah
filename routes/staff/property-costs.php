<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Owners\PropertyCostController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/finance/property-costs')
    ->name('finance.property-costs.')
    ->middleware(['auth', 'property.access', 'property.live', 'unit-owners'])
    ->scopeBindings()
    ->group(function (): void {
        Route::get('/', [PropertyCostController::class, 'index'])
            ->middleware('can:'.PermissionEnum::OwnerStatementsView->value)
            ->name('index');

        Route::middleware('can:'.PermissionEnum::OwnerStatementsManage->value)->group(function (): void {
            Route::post('/', [PropertyCostController::class, 'store'])->name('store');
            Route::put('{propertyCost}', [PropertyCostController::class, 'update'])->name('update');
            Route::post('{propertyCost}/stop', [PropertyCostController::class, 'stop'])->name('stop');
            Route::delete('{propertyCost}', [PropertyCostController::class, 'destroy'])->name('destroy');
        });
    });
