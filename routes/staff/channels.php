<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Channels\ChannelController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/channels')
    ->name('channels.')
    ->middleware(['auth', 'property.access', 'property.live', 'channels', 'can:'.PermissionEnum::ChannelView->value])
    ->group(function (): void {
        Route::get('/', [ChannelController::class, 'index'])->name('index');
    });
