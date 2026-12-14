<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\CityLedger\AgingController;
use App\Http\Controllers\CityLedger\CompanyDocumentController;
use App\Http\Middleware\EnsureCityLedgerScope;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/finance/city-ledger')
    ->name('finance.city-ledger.')
    ->middleware(['auth', 'property.access', EnsureCityLedgerScope::class])
    ->group(function (): void {
        Route::middleware('can:'.PermissionEnum::CompanyView->value)->group(function (): void {
            Route::get('aging', [AgingController::class, 'show'])->name('aging');
            Route::get('aging.csv', [AgingController::class, 'csv'])->name('aging.csv');
            Route::get('aging.pdf', [CompanyDocumentController::class, 'aging'])->name('aging.pdf');
        });
    });
