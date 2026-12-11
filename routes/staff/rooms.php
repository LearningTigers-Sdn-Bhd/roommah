<?php

declare(strict_types=1);

use App\Http\Controllers\Rooms\RoomTypeController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/settings/room-types')
    ->name('rooms.room-types.')
    ->middleware(['auth', 'property.access'])
    ->scopeBindings()
    ->group(function (): void {
        Route::get('/', [RoomTypeController::class, 'index'])
            ->middleware('can:rooms.view')
            ->name('index');

        Route::get('{roomType}', [RoomTypeController::class, 'edit'])
            ->middleware('can:rooms.view')
            ->name('edit');

        Route::middleware('can:rooms.manage')->group(function (): void {
            Route::post('/', [RoomTypeController::class, 'store'])->name('store');
            Route::put('order', [RoomTypeController::class, 'reorder'])->name('reorder');
            Route::put('{roomType}', [RoomTypeController::class, 'update'])->name('update');
            Route::post('{roomType}/archive', [RoomTypeController::class, 'archive'])->name('archive');
            Route::post('{roomType}/restore', [RoomTypeController::class, 'restore'])->name('restore');
        });
    });
