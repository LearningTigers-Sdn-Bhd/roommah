<?php

declare(strict_types=1);

use App\Http\Controllers\Packages\PackageSetupController;
use App\Http\Controllers\Rates\RateBulkController;
use App\Http\Controllers\Rates\RateCalendarController;
use App\Http\Controllers\Rates\RatePlanChildPriceController;
use App\Http\Controllers\Rates\RatePlanCompanyController;
use App\Http\Controllers\Rates\RatePlanController;
use App\Http\Controllers\Rates\RatePlanDerivationController;
use App\Http\Controllers\Rates\RatePlanPricingController;
use App\Http\Controllers\Rates\RatePlanRoomTypeController;
use App\Http\Controllers\Rates\RatePlanStatusController;
use App\Http\Controllers\Rates\RatePlanStayDiscountController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/settings/rate-plans')
    ->name('settings.rate-plans.')
    ->middleware(['auth', 'property.access', 'can:settings.manage'])
    ->scopeBindings()
    ->group(function (): void {
        Route::get('/', [RatePlanController::class, 'index'])->name('index');
        Route::post('/', [RatePlanController::class, 'store'])->name('store');
        Route::middleware('packages')->group(function (): void {
            Route::get('package-partners/{partner}', [PackageSetupController::class, 'partner'])->name('package.partner');
            Route::get('{ratePlan}/package', [PackageSetupController::class, 'show'])->name('package.show');
            Route::put('{ratePlan}/package', [PackageSetupController::class, 'update'])->name('package.update');
        });
        Route::put('order', [RatePlanStatusController::class, 'reorder'])->name('reorder');
        Route::get('{ratePlan}', [RatePlanController::class, 'edit'])->name('edit');
        Route::put('{ratePlan}', [RatePlanController::class, 'update'])->name('update');
        Route::post('{ratePlan}/archive', [RatePlanStatusController::class, 'archive'])->name('archive');
        Route::post('{ratePlan}/restore', [RatePlanStatusController::class, 'restore'])->name('restore');
        Route::get('{ratePlan}/room-types', [RatePlanRoomTypeController::class, 'edit'])->name('room-types.edit');
        Route::put('{ratePlan}/room-types', [RatePlanRoomTypeController::class, 'update'])->name('room-types.update');
        Route::get('{ratePlan}/pricing', [RatePlanPricingController::class, 'edit'])->name('pricing.edit');
        Route::put('{ratePlan}/pricing', [RatePlanPricingController::class, 'update'])->name('pricing.update');
        Route::post('{ratePlan}/pricing/extend', [RatePlanPricingController::class, 'extend'])->name('pricing.extend');
        Route::put('{ratePlan}/pricing/derivation', [RatePlanDerivationController::class, 'update'])->name('pricing.derivation.update');
        Route::post('{ratePlan}/pricing/derivation/preview', [RatePlanDerivationController::class, 'preview'])->name('pricing.derivation.preview');
        Route::get('{ratePlan}/saved-prices', [RateCalendarController::class, 'savedPrices'])->name('saved-prices.show');
        Route::post('{ratePlan}/derived', [RatePlanDerivationController::class, 'storeDerived'])->name('derived.store');
        Route::post('{ratePlan}/derived/preview', [RatePlanDerivationController::class, 'previewDerived'])->name('derived.preview');
        Route::get('{ratePlan}/companies', [RatePlanCompanyController::class, 'show'])->name('companies.show');
        Route::put('{ratePlan}/companies', [RatePlanCompanyController::class, 'update'])->name('companies.update');
        Route::put('{ratePlan}/companies/{company}', [RatePlanCompanyController::class, 'switchCompany'])->name('companies.switch');
        Route::get('{ratePlan}/child-prices', [RatePlanChildPriceController::class, 'edit'])->name('child-prices.edit');
        Route::put('{ratePlan}/child-prices', [RatePlanChildPriceController::class, 'update'])->name('child-prices.update');
        Route::get('{ratePlan}/discounts', [RatePlanStayDiscountController::class, 'edit'])->name('discounts.edit');
        Route::put('{ratePlan}/discounts', [RatePlanStayDiscountController::class, 'update'])->name('discounts.update');
        Route::post('{ratePlan}/discounts/copy', [RatePlanStayDiscountController::class, 'copy'])->name('discounts.copy');
    });

Route::prefix('p/{property:code}/rates/calendar')
    ->name('rates.')
    ->middleware(['auth', 'property.access'])
    ->scopeBindings()
    ->group(function (): void {
        Route::get('/', [RateCalendarController::class, 'index'])
            ->middleware('can:rates.view')
            ->name('calendar');

        Route::middleware('can:rates.manage')->group(function (): void {
            Route::put('changes', [RateCalendarController::class, 'updateMany'])->name('calendar.changes');
            Route::post('{ratePlan}/extend', [RateCalendarController::class, 'extend'])->name('calendar.extend');
            Route::get('bulk', [RateBulkController::class, 'edit'])->name('calendar.bulk');
            Route::post('bulk/preview', [RateBulkController::class, 'preview'])->name('calendar.bulk.preview');
            Route::put('bulk', [RateBulkController::class, 'saveMany'])->name('calendar.bulk.save');
            Route::put('bulk/{ratePlan}', [RateBulkController::class, 'updateOne'])->name('calendar.bulk.update');
        });
    });
