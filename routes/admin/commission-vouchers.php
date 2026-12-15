<?php

declare(strict_types=1);

use App\Http\Controllers\Commissions\AdminVoucherController;
use Illuminate\Support\Facades\Route;

Route::prefix('commissions/vouchers')->name('commissions.vouchers.')->middleware('admin.2fa')->group(function (): void {
    Route::get('/', [AdminVoucherController::class, 'index'])->name('index');
    Route::get('{voucher}', [AdminVoucherController::class, 'show'])->where('voucher', '[0-9]{1,18}')->name('show');
    Route::put('{voucher}/approve', [AdminVoucherController::class, 'approve'])->where('voucher', '[0-9]{1,18}')->name('approve');
    Route::put('{voucher}/paid', [AdminVoucherController::class, 'paid'])->where('voucher', '[0-9]{1,18}')->name('paid');
    Route::post('{voucher}/adjustments', [AdminVoucherController::class, 'adjustment'])->where('voucher', '[0-9]{1,18}')->name('adjustments.store');
});
