<?php

declare(strict_types=1);

use App\Http\Controllers\Commissions\AdminVoucherController;
use Illuminate\Support\Facades\Route;

Route::prefix('commissions/vouchers')->name('commissions.vouchers.')->middleware('admin.2fa')->group(function (): void {
    Route::get('/', [AdminVoucherController::class, 'index'])->name('index');
    Route::get('{voucher}', [AdminVoucherController::class, 'show'])->whereNumber('voucher')->name('show');
    Route::put('{voucher}/approve', [AdminVoucherController::class, 'approve'])->whereNumber('voucher')->name('approve');
    Route::put('{voucher}/paid', [AdminVoucherController::class, 'paid'])->whereNumber('voucher')->name('paid');
    Route::post('{voucher}/adjustments', [AdminVoucherController::class, 'adjustment'])->whereNumber('voucher')->name('adjustments.store');
});
