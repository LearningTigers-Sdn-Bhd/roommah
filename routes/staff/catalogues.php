<?php

declare(strict_types=1);

use App\Http\Controllers\Catalogues\BankAccountController;
use App\Http\Controllers\Catalogues\ChargeItemController;
use App\Http\Controllers\Catalogues\DiscountController;
use App\Http\Controllers\Catalogues\PaymentMethodController;
use App\Http\Controllers\Catalogues\TaxController;
use App\Http\Controllers\Catalogues\TransactionCodeController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/settings')
    ->name('catalogues.')
    ->middleware(['auth', 'property.access', 'can:settings.manage'])
    ->scopeBindings()
    ->group(function (): void {
        Route::get('transaction-codes', [TransactionCodeController::class, 'index'])->name('transaction-codes.index');

        Route::prefix('taxes')->name('taxes.')->group(function (): void {
            Route::get('/', [TaxController::class, 'index'])->name('index');
            Route::post('/', [TaxController::class, 'store'])->name('store');
            Route::put('{tax}', [TaxController::class, 'update'])->name('update');
        });

        Route::prefix('charge-items')->name('charge-items.')->group(function (): void {
            Route::get('/', [ChargeItemController::class, 'index'])->name('index');
            Route::post('/', [ChargeItemController::class, 'store'])->name('store');
            Route::put('order', [ChargeItemController::class, 'reorder'])->name('reorder');
            Route::put('{chargeItem}', [ChargeItemController::class, 'update'])->name('update');
        });
        Route::prefix('payment-methods')->name('payment-methods.')->group(function (): void {
            Route::get('/', [PaymentMethodController::class, 'index'])->name('index');
            Route::post('/', [PaymentMethodController::class, 'store'])->name('store');
            Route::put('order', [PaymentMethodController::class, 'reorder'])->name('reorder');
            Route::put('{paymentMethod}', [PaymentMethodController::class, 'update'])->name('update');
        });
        Route::prefix('discounts')->name('discounts.')->group(function (): void {
            Route::get('/', [DiscountController::class, 'index'])->name('index');
            Route::post('/', [DiscountController::class, 'store'])->name('store');
            Route::put('order', [DiscountController::class, 'reorder'])->name('reorder');
            Route::put('{discount}', [DiscountController::class, 'update'])->name('update');
        });
        Route::prefix('bank-accounts')->name('bank-accounts.')->group(function (): void {
            Route::get('/', [BankAccountController::class, 'index'])->name('index');
            Route::post('/', [BankAccountController::class, 'store'])->name('store');
            Route::put('order', [BankAccountController::class, 'reorder'])->name('reorder');
            Route::put('{bankAccount}', [BankAccountController::class, 'update'])->name('update');
            Route::delete('{bankAccount}', [BankAccountController::class, 'destroy'])->name('destroy');
        });
    });
