<?php

declare(strict_types=1);

use App\Http\Controllers\Platform\AdminDashboardController;
use App\Http\Controllers\Platform\PlatformAdminController;
use App\Http\Controllers\Platform\PlatformSettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'can:admin'])
    ->group(function (): void {
        Route::get('/', AdminDashboardController::class)->name('dashboard');

        Route::get('/admins', [PlatformAdminController::class, 'index'])->name('admins.index');
        Route::post('/admins', [PlatformAdminController::class, 'store'])
            ->middleware('admin.2fa')
            ->name('admins.store');
        Route::delete('/admins/{user}', [PlatformAdminController::class, 'destroy'])
            ->middleware('admin.2fa')
            ->name('admins.destroy');

        Route::get('/settings', [PlatformSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [PlatformSettingsController::class, 'update'])
            ->middleware('admin.2fa')
            ->name('settings.update');
    });
