<?php

declare(strict_types=1);

use App\Http\Controllers\Rooms\BedController;
use App\Http\Controllers\Rooms\RoomArchiveController;
use App\Http\Controllers\Rooms\RoomBlockBulkController;
use App\Http\Controllers\Rooms\RoomBlockController;
use App\Http\Controllers\Rooms\RoomBlockPageController;
use App\Http\Controllers\Rooms\RoomBulkController;
use App\Http\Controllers\Rooms\RoomController;
use App\Http\Controllers\Rooms\RoomGeneratorController;
use App\Http\Controllers\Rooms\RoomGroupController;
use App\Http\Controllers\Rooms\RoomOrderController;
use App\Http\Controllers\Rooms\RoomPageController;
use App\Http\Controllers\Rooms\RoomTypeAmenityController;
use App\Http\Controllers\Rooms\RoomTypeController;
use App\Http\Controllers\Rooms\RoomTypePhotoController;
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

        Route::get('{roomType}/photos/{photo}', [RoomTypePhotoController::class, 'show'])
            ->middleware('can:rooms.view')
            ->name('photos.show');

        Route::middleware('can:rooms.manage')->group(function (): void {
            Route::post('/', [RoomTypeController::class, 'store'])->name('store');
            Route::put('order', [RoomTypeController::class, 'reorder'])->name('reorder');
            Route::put('{roomType}', [RoomTypeController::class, 'update'])->name('update');
            Route::post('{roomType}/photos', [RoomTypePhotoController::class, 'store'])->name('photos.store');
            Route::put('{roomType}/photos/order', [RoomTypePhotoController::class, 'reorder'])->name('photos.reorder');
            Route::delete('{roomType}/photos/{photo}', [RoomTypePhotoController::class, 'destroy'])->name('photos.destroy');
            Route::put('{roomType}/amenities', [RoomTypeAmenityController::class, 'update'])->name('amenities.update');
            Route::post('{roomType}/archive', [RoomTypeController::class, 'archive'])->name('archive');
            Route::post('{roomType}/restore', [RoomTypeController::class, 'restore'])->name('restore');
        });
    });

Route::prefix('p/{property:code}/settings/rooms')
    ->name('rooms.rooms.')
    ->middleware(['auth', 'property.access'])
    ->scopeBindings()
    ->group(function (): void {
        Route::get('/', RoomPageController::class)
            ->middleware('can:rooms.view')
            ->name('index');

        Route::middleware('can:rooms.manage')->group(function (): void {
            Route::post('/', [RoomController::class, 'store'])->name('store');
            Route::post('generate/preview', [RoomGeneratorController::class, 'preview'])->name('generate.preview');
            Route::post('generate', [RoomGeneratorController::class, 'store'])->name('generate');
            Route::post('change-type', [RoomBulkController::class, 'changeType'])->name('change-type');
            Route::post('archive-many', [RoomBulkController::class, 'archiveMany'])->name('archive-many');
            Route::put('order', RoomOrderController::class)->name('reorder');

            Route::put('{room}', [RoomController::class, 'update'])->name('update');
            Route::post('{room}/archive', [RoomArchiveController::class, 'archive'])->name('archive');
            Route::post('{room}/restore', [RoomArchiveController::class, 'restore'])->name('restore');
        });

        // The feature middleware runs before the permission check, so a bed route is a 404
        // rather than a 403 while bed room types are off.
        Route::middleware(['beds', 'can:rooms.manage'])->group(function (): void {
            Route::post('beds/generate', [BedController::class, 'generate'])->name('beds.generate');
            Route::post('{room}/beds', [BedController::class, 'store'])->name('beds.store');
            Route::put('{room}/beds/{bed}', [BedController::class, 'update'])->name('beds.update');
            Route::post('{room}/beds/{bed}/archive', [BedController::class, 'archive'])->name('beds.archive');
            Route::post('{room}/beds/{bed}/restore', [BedController::class, 'restore'])->name('beds.restore');
        });
    });

Route::prefix('p/{property:code}/front-desk/room-blocks')
    ->name('rooms.room-blocks.')
    ->middleware(['auth', 'property.access', 'can:rooms.block'])
    ->scopeBindings()
    ->group(function (): void {
        Route::get('/', RoomBlockPageController::class)->name('index');
        Route::post('/', [RoomBlockController::class, 'store'])->name('store');
        Route::post('bulk-end', [RoomBlockBulkController::class, 'end'])->name('bulk-end');
        Route::post('bulk-cancel', [RoomBlockBulkController::class, 'cancel'])->name('bulk-cancel');
        Route::put('{roomBlock}', [RoomBlockController::class, 'update'])->name('update');
        Route::post('{roomBlock}/end', [RoomBlockController::class, 'end'])->name('end');
        Route::post('{roomBlock}/cancel', [RoomBlockController::class, 'cancel'])->name('cancel');
    });

Route::prefix('p/{property:code}/settings/room-groups')
    ->name('rooms.room-groups.')
    ->middleware(['auth', 'property.access', 'can:rooms.manage'])
    ->scopeBindings()
    ->group(function (): void {
        Route::post('/', [RoomGroupController::class, 'store'])->name('store');
        Route::put('order', [RoomGroupController::class, 'reorder'])->name('reorder');
        Route::put('{roomGroup}', [RoomGroupController::class, 'update'])->name('update');
        Route::delete('{roomGroup}', [RoomGroupController::class, 'destroy'])->name('destroy');
    });
