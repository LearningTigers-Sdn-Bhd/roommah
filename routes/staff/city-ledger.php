<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\CityLedger\CancellationRequestController;
use App\Http\Controllers\CityLedger\CompanyBillingController;
use App\Http\Controllers\CityLedger\CompanyBulkController;
use App\Http\Controllers\CityLedger\CompanyController;
use App\Http\Controllers\CityLedger\CompanyStatementController;
use App\Http\Controllers\CityLedger\CompanyStatusController;
use App\Http\Controllers\CityLedger\PaymentsDueController;
use App\Http\Controllers\Portal\CompanyPortalLoginController;
use App\Http\Middleware\EnsureCityLedgerScope;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/finance/city-ledger')
    ->name('finance.city-ledger.')
    ->middleware(['auth', 'property.access', EnsureCityLedgerScope::class])
    ->group(function (): void {
        Route::middleware('can:'.PermissionEnum::CompanyView->value)->group(function (): void {
            Route::get('payments-due', PaymentsDueController::class)->name('payments-due');
            Route::get('cancellation-requests', [CancellationRequestController::class, 'index'])->name('cancellation-requests.index');
            Route::get('companies', [CompanyController::class, 'index'])->name('companies.index');
            Route::get('companies/{company}', [CompanyController::class, 'show'])->name('companies.show');
            Route::get('companies/{company}/statement', [CompanyStatementController::class, 'show'])->name('companies.statement');
        });

        Route::post('cancellation-requests/{reservation}/resolve', [CancellationRequestController::class, 'resolve'])
            ->middleware('can:'.PermissionEnum::ReservationsManage->value)
            ->name('cancellation-requests.resolve');

        Route::middleware('can:'.PermissionEnum::CompanyManage->value)->group(function (): void {
            Route::get('companies/bulk/new', [CompanyBulkController::class, 'create'])->name('companies.bulk.create');
            Route::post('companies/bulk', [CompanyBulkController::class, 'store'])->name('companies.bulk.store');
            Route::post('companies', [CompanyController::class, 'store'])->name('companies.store');
            Route::put('companies/{company}', [CompanyController::class, 'update'])->name('companies.update');
            Route::put('companies/{company}/billing', [CompanyBillingController::class, 'update'])->name('companies.billing.update');
            Route::post('companies/{company}/suspend', [CompanyStatusController::class, 'suspend'])->name('companies.suspend');
            Route::post('companies/{company}/reactivate', [CompanyStatusController::class, 'reactivate'])->name('companies.reactivate');
            Route::put('companies/{company}/portal', [CompanyPortalLoginController::class, 'update'])->name('companies.portal.update');
        });
    });
