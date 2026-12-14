<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Meals\MealCountController;
use App\Http\Controllers\Meals\MealPeriodController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}')
    ->middleware(['auth', 'property.access', 'meals'])
    ->group(function (): void {
        Route::prefix('settings/meal-periods')
            ->name('settings.meal-periods.')
            ->middleware('can:'.PermissionEnum::SettingsManage->value)
            ->group(function (): void {
                Route::get('/', [MealPeriodController::class, 'index'])->name('index');
                Route::put('/', [MealPeriodController::class, 'update'])->name('update');
            });

        Route::get('reports/meal-counts', MealCountController::class)
            ->middleware('can:'.PermissionEnum::ReportsView->value)
            ->name('reports.meal-counts');
    });
