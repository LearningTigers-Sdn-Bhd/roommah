<?php

declare(strict_types=1);

use App\Http\Controllers\BusinessDates\BusinessDateController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}')
    ->name('property.')
    ->middleware(['auth', 'property.access', 'can:access-property,property'])
    ->group(function (): void {
        Route::get('/business-date', [BusinessDateController::class, 'show'])->name('business-date.show');
    });
