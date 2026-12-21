<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\CityLedger\ReservationSettlementController;
use App\Http\Controllers\Reservations\ReservationFolioController;
use App\Http\Controllers\Reservations\ReservationFolioLifecycleController;
use App\Http\Controllers\Reservations\ReservationFolioVoucherController;
use App\Http\Controllers\Reservations\ReservationManualFolioController;
use App\Http\Controllers\Reservations\ReservationPaymentController;
use App\Http\Controllers\Reservations\ReservationRoutingController;
use App\Http\Controllers\Reservations\ReservationTaxController;
use App\Http\Middleware\ReadFolioSnapshot;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/reservations/{reservation}')
    ->name('reservations.')
    ->middleware(['auth', 'property.access'])
    ->scopeBindings()
    ->group(function (): void {
        Route::get('folio', [ReservationFolioController::class, 'show'])
            ->middleware('can:'.PermissionEnum::ReservationsView->value)
            ->middleware(ReadFolioSnapshot::class)->name('folio');

        Route::get('units/{unit}/voucher', [ReservationFolioVoucherController::class, 'forUnit'])
            ->middleware(['can:'.PermissionEnum::FolioPrintVoucher->value, ReadFolioSnapshot::class])
            ->name('units.voucher');

        Route::post('units/{unit}/charges', [ReservationFolioController::class, 'storeUnitCharge'])
            ->middleware('can:'.PermissionEnum::FolioPostCharge->value)
            ->name('units.charges.store');

        Route::post('payments/quote', [ReservationPaymentController::class, 'quote'])
            ->middleware('can:'.PermissionEnum::PaymentRecord->value)
            ->name('payments.quote');

        Route::post('units/{unit}/payments', [ReservationPaymentController::class, 'storeForUnit'])
            ->middleware('can:'.PermissionEnum::PaymentRecord->value)
            ->name('units.payments.store');

        Route::post('tax-waivers', [ReservationTaxController::class, 'waiveGroupTax'])
            ->middleware('can:'.PermissionEnum::FolioWaiveTax->value)
            ->name('tax-waivers.store');
        Route::post('units/{unit}/tax-waivers', [ReservationTaxController::class, 'waiveUnitTax'])
            ->middleware('can:'.PermissionEnum::FolioWaiveTax->value)
            ->name('units.tax-waivers.store');
        Route::delete('units/{unit}/tax-waivers/{tax}', [ReservationTaxController::class, 'removeUnitTaxWaiver'])
            ->middleware('can:'.PermissionEnum::FolioWaiveTax->value)
            ->name('units.tax-waivers.destroy');

        Route::post('units/{unit}/opening-balance', [ReservationManualFolioController::class, 'storeOpeningBalance'])
            ->middleware('can:'.PermissionEnum::FolioManual->value)
            ->name('units.opening-balance.store');

        Route::post('routing-rules', [ReservationRoutingController::class, 'storeRule'])
            ->middleware('can:'.PermissionEnum::FolioTransfer->value)
            ->name('routing-rules.store');
        Route::delete('routing-rules/{rule}', [ReservationRoutingController::class, 'destroyRule'])
            ->middleware('can:'.PermissionEnum::FolioTransfer->value)
            ->name('routing-rules.destroy');
        Route::post('folio/move/preview', [ReservationRoutingController::class, 'previewMove'])
            ->middleware('can:'.PermissionEnum::FolioTransfer->value)
            ->name('folio.move.preview');
        Route::post('folio/move', [ReservationRoutingController::class, 'moveCharges'])
            ->middleware('can:'.PermissionEnum::FolioTransfer->value)
            ->name('folio.move.store');

        Route::prefix('folios/{folio}')
            ->name('folios.')
            ->group(function (): void {
                Route::post('charges', [ReservationFolioController::class, 'storeCharge'])
                    ->middleware('can:'.PermissionEnum::FolioPostCharge->value)
                    ->name('charges.store');
                Route::post('lines/{line}/reversal', [ReservationFolioController::class, 'reverse'])
                    ->middleware('can:'.PermissionEnum::FolioReverse->value)
                    ->name('lines.reverse');
                Route::post('discounts/quote', [ReservationFolioController::class, 'quoteDiscount'])
                    ->middleware('can:'.PermissionEnum::FolioDiscount->value)
                    ->name('discounts.quote');
                Route::post('discounts', [ReservationFolioController::class, 'storeDiscount'])
                    ->middleware('can:'.PermissionEnum::FolioDiscount->value)
                    ->name('discounts.store');
                Route::delete('lines/{line}/discount', [ReservationFolioController::class, 'destroyDiscount'])
                    ->middleware('can:'.PermissionEnum::FolioDiscount->value)
                    ->name('discounts.destroy');

                Route::post('payments', [ReservationPaymentController::class, 'storeForFolio'])
                    ->middleware('can:'.PermissionEnum::PaymentRecord->value)
                    ->name('payments.store');
                Route::post('payments/{payment}/refunds', [ReservationPaymentController::class, 'refund'])
                    ->middleware('can:'.PermissionEnum::PaymentRefund->value)
                    ->name('payments.refunds.store');
                Route::post('payments/{payment}/void', [ReservationPaymentController::class, 'void'])
                    ->middleware('can:'.PermissionEnum::PaymentRefund->value)
                    ->name('payments.void');
                Route::post('refund-credit', [ReservationPaymentController::class, 'refundCredit'])
                    ->middleware('can:'.PermissionEnum::PaymentRefund->value)
                    ->name('refund-credit.store');
                Route::post('online-refunds/{gatewayRefund}/retry', [ReservationPaymentController::class, 'retryOnlineRefund'])
                    ->where('gatewayRefund', '[0-9]{1,18}')
                    ->middleware('can:'.PermissionEnum::PaymentRefund->value)
                    ->name('online-refunds.retry');

                Route::post('lines/{line}/taxes', [ReservationTaxController::class, 'addLineTax'])
                    ->middleware('can:'.PermissionEnum::FolioManual->value)
                    ->name('lines.taxes.store');
                Route::delete('lines/{line}/taxes', [ReservationTaxController::class, 'removeLineTax'])
                    ->middleware('can:'.PermissionEnum::FolioManual->value)
                    ->name('lines.taxes.destroy');
                Route::post('lines/{line}/taxes/recalculate', [ReservationTaxController::class, 'recalculateLineTax'])
                    ->middleware('can:'.PermissionEnum::FolioManual->value)
                    ->name('lines.taxes.recalculate');

                Route::post('lines/{line}/split', [ReservationRoutingController::class, 'splitLine'])
                    ->middleware('can:'.PermissionEnum::FolioManual->value)
                    ->name('lines.split');
                Route::post('credit-moves', [ReservationRoutingController::class, 'moveCredit'])
                    ->middleware('can:'.PermissionEnum::PaymentRecord->value)
                    ->name('credit-moves.store');
                Route::post('lines/{line}/undo-credit-move', [ReservationRoutingController::class, 'undoCreditMove'])
                    ->middleware('can:'.PermissionEnum::PaymentRecord->value)
                    ->name('lines.undo-credit-move');

                Route::middleware('can:'.PermissionEnum::FolioManual->value)->group(function (): void {
                    Route::post('manual/preview', [ReservationManualFolioController::class, 'preview'])->name('manual.preview');
                    Route::post('manual', [ReservationManualFolioController::class, 'store'])->name('manual.store');
                    Route::put('lines/{line}/opening-balance', [ReservationManualFolioController::class, 'changeOpeningBalance'])->name('lines.opening-balance.update');
                    Route::get('lines/{line}/edit', [ReservationManualFolioController::class, 'showLineEdit'])->middleware(ReadFolioSnapshot::class)->name('lines.edit.show');
                    Route::post('lines/{line}/edit/preview', [ReservationManualFolioController::class, 'previewLineEdit'])->name('lines.edit.preview');
                    Route::post('lines/{line}/edit', [ReservationManualFolioController::class, 'editLine'])->name('lines.edit');
                });

                Route::post('close', [ReservationFolioLifecycleController::class, 'close'])
                    ->middleware('can:'.PermissionEnum::FolioClose->value)
                    ->name('close');
                Route::post('reopen', [ReservationFolioLifecycleController::class, 'reopen'])
                    ->middleware('can:'.PermissionEnum::FolioReopen->value)
                    ->name('reopen');
                Route::post('void', [ReservationFolioLifecycleController::class, 'void'])
                    ->middleware('can:'.PermissionEnum::FolioClose->value)
                    ->name('void');
                Route::post('city-ledger', [ReservationSettlementController::class, 'store'])
                    ->middleware('can:'.PermissionEnum::CityLedgerInvoice->value)
                    ->name('city-ledger');
                Route::get('voucher', [ReservationFolioVoucherController::class, 'forFolio'])
                    ->middleware(['can:'.PermissionEnum::FolioPrintVoucher->value, ReadFolioSnapshot::class])
                    ->name('voucher');
                Route::get('invoice.pdf', [ReservationFolioLifecycleController::class, 'invoice'])
                    ->middleware('can:'.PermissionEnum::FolioPrintVoucher->value)
                    ->middleware(ReadFolioSnapshot::class)->name('invoice');
                Route::get('payments/{payment}/receipt.pdf', [ReservationFolioLifecycleController::class, 'receipt'])
                    ->middleware('can:'.PermissionEnum::PaymentRecord->value)
                    ->middleware(ReadFolioSnapshot::class)->name('payments.receipt');
            });
    });
