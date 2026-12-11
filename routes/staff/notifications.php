<?php

declare(strict_types=1);

use App\Http\Controllers\Notifications\PropertyNotificationSettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/settings/notifications')
    ->name('property.settings.notifications.')
    ->middleware(['auth', 'property.access', 'can:settings.manage'])
    ->group(function (): void {
        Route::get('/', [PropertyNotificationSettingsController::class, 'index'])->name('index');
        Route::put('/{type}/{channel}', [PropertyNotificationSettingsController::class, 'update'])->name('update');
    });
