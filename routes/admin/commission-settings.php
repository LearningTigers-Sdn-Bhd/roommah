<?php

declare(strict_types=1);

use App\Http\Controllers\Commissions\CommissionRateController;
use App\Http\Controllers\Commissions\PropertyCommissionController;
use Illuminate\Support\Facades\Route;

Route::middleware('admin.2fa')->group(function (): void {
    Route::get('settings/commissions', [CommissionRateController::class, 'index'])->name('settings.commissions');
    Route::post('settings/commissions/rates', [CommissionRateController::class, 'store'])->name('settings.commissions.rates.store');

    Route::prefix('properties/{property:code}/commissions')->name('properties.commissions')->group(function (): void {
        Route::get('/', [PropertyCommissionController::class, 'index']);
        Route::post('periods', [PropertyCommissionController::class, 'start'])->name('.start');
        Route::put('periods/{commissionPeriod}/stop', [PropertyCommissionController::class, 'stop'])
            ->where('commissionPeriod', '[1-9][0-9]{0,18}')->name('.stop');
        Route::delete('periods/{commissionPeriod}', [PropertyCommissionController::class, 'cancel'])
            ->where('commissionPeriod', '[1-9][0-9]{0,18}')->name('.cancel');
    });
});
