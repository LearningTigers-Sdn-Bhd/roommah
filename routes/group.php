<?php

declare(strict_types=1);

use App\Http\Controllers\Group\GroupBookingsController;
use App\Http\Controllers\Group\GroupInsightsController;
use App\Http\Controllers\Group\GroupPropertyReportsController;
use App\Http\Middleware\EnsureGroupAccess;
use App\Services\Group\GroupPropertyReports;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/groups', [GroupInsightsController::class, 'index'])->name('group.index');

    Route::prefix('g/{propertyGroup}')->name('group.')->middleware(EnsureGroupAccess::class)->group(function (): void {
        Route::get('/dashboard', [GroupInsightsController::class, 'dashboard'])->name('dashboard');
        Route::get('/forecast', [GroupInsightsController::class, 'forecast'])->name('forecast');
        Route::get('/reports', [GroupInsightsController::class, 'reports'])->name('reports');
        Route::get('/property-reports/{report}', GroupPropertyReportsController::class)
            ->whereIn('report', GroupPropertyReports::REPORTS)->name('property-reports');
        Route::get('/reservations', GroupBookingsController::class)->name('reservations');
    });
});
