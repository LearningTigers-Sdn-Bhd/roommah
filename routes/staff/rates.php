<?php

declare(strict_types=1);

use App\Http\Controllers\Rates\RatePlanController;
use App\Http\Controllers\Rates\RatePlanRoomTypeController;
use App\Http\Controllers\Rates\RatePlanStatusController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/settings/rate-plans')
    ->name('settings.rate-plans.')
    ->middleware(['auth', 'property.access', 'can:settings.manage'])
    ->scopeBindings()
    ->group(function (): void {
        Route::get('/', [RatePlanController::class, 'index'])->name('index');
        Route::post('/', [RatePlanController::class, 'store'])->name('store');
        Route::put('order', [RatePlanStatusController::class, 'reorder'])->name('reorder');
        Route::get('{ratePlan}', [RatePlanController::class, 'edit'])->name('edit');
        Route::put('{ratePlan}', [RatePlanController::class, 'update'])->name('update');
        Route::post('{ratePlan}/archive', [RatePlanStatusController::class, 'archive'])->name('archive');
        Route::post('{ratePlan}/restore', [RatePlanStatusController::class, 'restore'])->name('restore');
        Route::get('{ratePlan}/room-types', [RatePlanRoomTypeController::class, 'edit'])->name('room-types.edit');
        Route::put('{ratePlan}/room-types', [RatePlanRoomTypeController::class, 'update'])->name('room-types.update');
    });
