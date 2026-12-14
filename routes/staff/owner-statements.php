<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Owners\OwnerPaymentController;
use App\Http\Controllers\Owners\OwnerStatementController;
use App\Http\Controllers\Owners\OwnerStatementPdfController;
use App\Services\Owners\OwnerStatementMonth;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/finance/owner-statements')
    ->name('finance.owner-statements.')
    ->middleware(['auth', 'property.access', 'property.live', 'unit-owners'])
    ->scopeBindings()
    ->group(function (): void {
        Route::middleware('can:'.PermissionEnum::OwnerStatementsView->value)->group(function (): void {
            Route::get('/', [OwnerStatementController::class, 'index'])->name('index');
            Route::get('{unitOwner}/forecast', [OwnerStatementController::class, 'forecast'])->name('forecast');
            Route::get('{unitOwner}/{month}', [OwnerStatementController::class, 'show'])->where('month', OwnerStatementMonth::PATTERN)->name('show');
            Route::get('{unitOwner}/{month}/pdf', OwnerStatementPdfController::class)->where('month', OwnerStatementMonth::PATTERN)->name('pdf');
        });

        Route::middleware('can:'.PermissionEnum::OwnerStatementsManage->value)->group(function (): void {
            Route::post('{month}/issue-all', [OwnerStatementController::class, 'issueAll'])->where('month', OwnerStatementMonth::PATTERN)->name('issue-all');
            Route::post('{unitOwner}/{month}/issue', [OwnerStatementController::class, 'issue'])->where('month', OwnerStatementMonth::PATTERN)->name('issue');
            Route::post('{unitOwner}/{month}/void', [OwnerStatementController::class, 'void'])->where('month', OwnerStatementMonth::PATTERN)->name('void');
            Route::post('{unitOwner}/{month}/payments', [OwnerPaymentController::class, 'store'])->where('month', OwnerStatementMonth::PATTERN)->name('payments.store');
        });
    });
