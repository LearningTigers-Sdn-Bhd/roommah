<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Events\EventFolioController;
use App\Http\Controllers\Events\EventFolioLifecycleController;
use App\Http\Controllers\Events\EventPaymentController;
use App\Http\Middleware\ReadFolioSnapshot;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/events/{event}')
    ->name('events.')
    ->middleware(['auth', 'property.access', 'facilities'])
    ->scopeBindings()
    ->group(function (): void {
        $can = static fn (PermissionEnum $permission): string => 'can:'.$permission->value;

        Route::post('payments/quote', [EventPaymentController::class, 'quote'])
            ->middleware($can(PermissionEnum::PaymentRecord))->name('payments.quote');

        Route::prefix('folios/{folio}')->name('folios.')->group(function () use ($can): void {
            Route::post('charges', [EventFolioController::class, 'storeCharge'])
                ->middleware($can(PermissionEnum::FolioPostCharge))->name('charges.store');
            Route::post('lines/{line}/reversal', [EventFolioController::class, 'reverse'])
                ->middleware($can(PermissionEnum::FolioReverse))->name('lines.reverse');
            Route::post('discounts/quote', [EventFolioController::class, 'quoteDiscount'])
                ->middleware($can(PermissionEnum::FolioDiscount))->name('discounts.quote');
            Route::post('discounts', [EventFolioController::class, 'storeDiscount'])
                ->middleware($can(PermissionEnum::FolioDiscount))->name('discounts.store');
            Route::delete('lines/{line}/discount', [EventFolioController::class, 'destroyDiscount'])
                ->middleware($can(PermissionEnum::FolioDiscount))->name('discounts.destroy');

            Route::post('city-ledger', [EventFolioLifecycleController::class, 'settleCityLedger'])
                ->middleware($can(PermissionEnum::CityLedgerInvoice))->name('city-ledger');
            Route::post('close', [EventFolioLifecycleController::class, 'close'])
                ->middleware($can(PermissionEnum::FolioClose))->name('close');
            Route::post('reopen', [EventFolioLifecycleController::class, 'reopen'])
                ->middleware($can(PermissionEnum::FolioReopen))->name('reopen');
            Route::post('void-invoice-and-reopen', [EventFolioLifecycleController::class, 'voidInvoiceAndReopen'])
                ->middleware([$can(PermissionEnum::CityLedgerInvoice), $can(PermissionEnum::FolioReopen)])->name('void-invoice-and-reopen');
            Route::get('voucher', [EventFolioLifecycleController::class, 'voucher'])
                ->middleware([$can(PermissionEnum::FolioPrintVoucher), ReadFolioSnapshot::class])->name('voucher');
            Route::get('invoice.pdf', [EventFolioLifecycleController::class, 'invoice'])
                ->middleware([$can(PermissionEnum::FolioPrintVoucher), ReadFolioSnapshot::class])->name('invoice');

            Route::post('payments', [EventPaymentController::class, 'store'])
                ->middleware($can(PermissionEnum::PaymentRecord))->name('payments.store');
            Route::post('payments/{payment}/refunds', [EventPaymentController::class, 'refund'])
                ->middleware($can(PermissionEnum::PaymentRefund))->name('payments.refunds.store');
            Route::post('payments/{payment}/void', [EventPaymentController::class, 'void'])
                ->middleware($can(PermissionEnum::PaymentRefund))->name('payments.void');
            Route::post('refund-credit', [EventPaymentController::class, 'refundCredit'])
                ->middleware($can(PermissionEnum::PaymentRefund))->name('refund-credit.store');
            Route::get('payments/{payment}/receipt.pdf', [EventPaymentController::class, 'receipt'])
                ->middleware([$can(PermissionEnum::PaymentRecord), ReadFolioSnapshot::class])->name('payments.receipt');
        });
    });
