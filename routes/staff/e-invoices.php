<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\EInvoice\EInvoiceCancelController;
use App\Http\Controllers\EInvoice\EInvoiceCityLedgerController;
use App\Http\Controllers\EInvoice\EInvoiceCreditNoteController;
use App\Http\Controllers\EInvoice\EInvoiceFolioController;
use App\Http\Controllers\EInvoice\EInvoiceMonthlyController;
use App\Http\Controllers\EInvoice\EInvoiceSettingsController;
use App\Http\Controllers\EInvoice\EInvoiceSubmissionController;
use App\Http\Middleware\EnsureEInvoicingIsActive;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/finance/e-invoices')
    ->name('finance.e-invoices.')
    ->middleware(['auth', 'property.access', EnsureEInvoicingIsActive::class])
    ->group(function (): void {
        Route::middleware('can:'.PermissionEnum::EInvoiceView->value)->group(function (): void {
            Route::get('/', [EInvoiceSubmissionController::class, 'index'])->name('index');
            Route::get('settings', [EInvoiceSettingsController::class, 'edit'])->name('settings.edit');
            Route::get('{submission}', [EInvoiceSubmissionController::class, 'show'])->where('submission', '[1-9][0-9]{0,17}')->name('show');
        });

        Route::middleware('can:'.PermissionEnum::EInvoiceManage->value)->group(function (): void {
            Route::put('settings', [EInvoiceSettingsController::class, 'update'])->name('settings.update');
            Route::post('folios/{folio}', [EInvoiceFolioController::class, 'store'])->where('folio', '[1-9][0-9]{0,17}')->name('folios.store');
            Route::post('monthly', [EInvoiceMonthlyController::class, 'store'])->name('monthly.store');
            Route::post('city-ledger/{arInvoice}', [EInvoiceCityLedgerController::class, 'store'])->where('arInvoice', '[1-9][0-9]{0,17}')->name('city-ledger.store');
            Route::post('{submission}/refresh', [EInvoiceSubmissionController::class, 'refresh'])->where('submission', '[1-9][0-9]{0,17}')->name('refresh');
            Route::post('{submission}/cancel', [EInvoiceCancelController::class, 'cancel'])->where('submission', '[1-9][0-9]{0,17}')->name('cancel');
            Route::post('{submission}/credit-notes', [EInvoiceCreditNoteController::class, 'store'])->where('submission', '[1-9][0-9]{0,17}')->name('credit-notes.store');
        });
    });
