<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\CityLedger\ArInvoiceActionController;
use App\Http\Controllers\CityLedger\ArInvoiceController;
use App\Http\Controllers\CityLedger\CompanyDocumentController;
use App\Http\Middleware\EnsureCityLedgerScope;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/finance/city-ledger')
    ->name('finance.city-ledger.')
    ->middleware(['auth', 'property.access', EnsureCityLedgerScope::class])
    ->group(function (): void {
        Route::middleware('can:'.PermissionEnum::CompanyView->value)->group(function (): void {
            Route::get('companies/{company}/statement.pdf', [CompanyDocumentController::class, 'statement'])->name('companies.statement.pdf');
            Route::get('invoices', [ArInvoiceController::class, 'index'])->name('invoices.index');
            Route::get('invoices/{invoice}', [ArInvoiceController::class, 'show'])->name('invoices.show');
            Route::get('invoices/{invoice}/pdf', [CompanyDocumentController::class, 'invoice'])->name('invoices.pdf');
        });

        Route::post('invoices/{invoice}/credit-notes', [ArInvoiceActionController::class, 'creditNote'])
            ->middleware('can:'.PermissionEnum::CityLedgerCreditNote->value)
            ->name('invoices.credit-notes.store');

        // Credit notes and invoices have separate permissions.
        Route::post('invoices/{invoice}/void', [ArInvoiceActionController::class, 'void'])->middleware('can:void-document,invoice')->name('invoices.void');

        Route::middleware('can:'.PermissionEnum::CityLedgerInvoice->value)->group(function (): void {
            Route::post('invoices/{invoice}/void-and-reopen', [ArInvoiceActionController::class, 'voidAndReopen'])->name('invoices.void-and-reopen');
        });
    });
