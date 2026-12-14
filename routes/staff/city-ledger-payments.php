<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\CityLedger\ArAllocationController;
use App\Http\Controllers\CityLedger\ArPaymentController;
use App\Http\Controllers\CityLedger\CompanyDocumentController;
use App\Http\Controllers\CityLedger\PaymentProofReviewController;
use App\Http\Middleware\EnsureCityLedgerScope;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/finance/city-ledger')
    ->name('finance.city-ledger.')
    ->middleware(['auth', 'property.access', EnsureCityLedgerScope::class])
    ->group(function (): void {
        Route::middleware('can:'.PermissionEnum::CompanyView->value)->group(function (): void {
            Route::get('companies/{company}/payments', [ArPaymentController::class, 'index'])->name('companies.payments.index');
            Route::get('companies/{company}/payments/{payment}/receipt.pdf', [CompanyDocumentController::class, 'receipt'])->name('companies.payments.receipt');
            Route::get('proofs/{proof}/file', [PaymentProofReviewController::class, 'file'])->name('proofs.file');
        });

        Route::middleware('can:'.PermissionEnum::CityLedgerPayment->value)->group(function (): void {
            Route::post('companies/{company}/payments', [ArPaymentController::class, 'store'])->name('companies.payments.store');
            Route::post('companies/{company}/payments/reference-check', [ArPaymentController::class, 'referenceCheck'])->name('companies.payments.reference-check');
            Route::post('companies/{company}/payments/{payment}/void', [ArPaymentController::class, 'void'])->name('companies.payments.void');
        });

        Route::middleware('can:'.PermissionEnum::CityLedgerAllocate->value)->group(function (): void {
            Route::post('companies/{company}/payments/{payment}/allocations', [ArAllocationController::class, 'store'])->name('companies.payments.allocations.store');
            Route::post('companies/{company}/payments/{payment}/allocations/{allocation}/reverse', [ArAllocationController::class, 'reverse'])->name('companies.payments.allocations.reverse');
        });

        Route::middleware('can:'.PermissionEnum::PaymentProofReview->value)->group(function (): void {
            Route::post('proofs/{proof}/accept', [PaymentProofReviewController::class, 'accept'])->name('proofs.accept');
            Route::post('proofs/{proof}/reject', [PaymentProofReviewController::class, 'reject'])->name('proofs.reject');
        });
    });
