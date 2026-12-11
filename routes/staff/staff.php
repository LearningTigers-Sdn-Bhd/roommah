<?php

declare(strict_types=1);

use App\Http\Controllers\Staff\RoleController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}')
    ->name('property.')
    ->middleware(['auth', 'property.access'])
    ->group(function (): void {
        Route::prefix('settings/roles')
            ->name('settings.roles.')
            ->middleware('can:roles.manage')
            ->group(function (): void {
                Route::get('/', [RoleController::class, 'index'])->name('index');
                Route::post('/', [RoleController::class, 'store'])->name('store');
                Route::put('/', [RoleController::class, 'update'])->name('update');
            });
    });
