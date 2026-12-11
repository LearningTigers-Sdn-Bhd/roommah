<?php

declare(strict_types=1);

use App\Http\Controllers\Catalogues\ChargeItemController;
use App\Http\Controllers\Catalogues\TransactionCodeController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/settings')
    ->name('catalogues.')
    ->middleware(['auth', 'property.access', 'can:settings.manage'])
    ->scopeBindings()
    ->group(function (): void {
        Route::get('transaction-codes', [TransactionCodeController::class, 'index'])->name('transaction-codes.index');

        Route::prefix('charge-items')->name('charge-items.')->group(function (): void {
            Route::get('/', [ChargeItemController::class, 'index'])->name('index');
            Route::post('/', [ChargeItemController::class, 'store'])->name('store');
            Route::put('order', [ChargeItemController::class, 'reorder'])->name('reorder');
            Route::put('{chargeItem}', [ChargeItemController::class, 'update'])->name('update');
        });
    });
