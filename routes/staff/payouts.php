<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Commissions\PropertyPayoutController;
use App\Http\Middleware\EnsurePayoutsAreShown;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/finance/payouts')
    ->name('finance.payouts.')
    ->middleware(['auth', 'property.access', 'can:'.PermissionEnum::PayoutsView->value, EnsurePayoutsAreShown::class])
    ->group(function (): void {
        Route::get('/', [PropertyPayoutController::class, 'index'])->name('index');
        Route::get('vouchers', [PropertyPayoutController::class, 'vouchers'])->name('vouchers');
        Route::get('vouchers/{payoutVoucher}', [PropertyPayoutController::class, 'voucher'])
            ->where('payoutVoucher', '[0-9]{1,18}')->name('vouchers.show');
    });
