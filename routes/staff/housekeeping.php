<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Housekeeping\HousekeepingBoardController;
use App\Http\Controllers\Housekeeping\HousekeepingOperationsController;
use App\Http\Controllers\Housekeeping\RoomCleaningController;
use App\Http\Controllers\Reports\HousekeepingSheetController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/housekeeping')
    ->name('housekeeping.')
    ->middleware(['auth', 'property.access'])
    ->scopeBindings()
    ->group(function (): void {
        Route::middleware('can:'.PermissionEnum::HousekeepingView->value)->group(function (): void {
            Route::get('/', [HousekeepingBoardController::class, 'index'])->name('index');
            Route::get('/print.pdf', [HousekeepingSheetController::class, 'printSheet'])->name('print');
            Route::get('/export', [HousekeepingSheetController::class, 'export'])->name('export');
        });

        Route::middleware('can:'.PermissionEnum::HousekeepingUpdate->value)->group(function (): void {
            Route::post('/rooms/bulk', [HousekeepingOperationsController::class, 'bulk'])->name('rooms.bulk');
            Route::put('/rooms/{room}/status', [HousekeepingBoardController::class, 'updateStatus'])->name('rooms.status');
            Route::put('/rooms/{room}/beds/{bed}/status', [HousekeepingBoardController::class, 'updateBedStatus'])->name('rooms.beds.status');
            Route::put('/rooms/{room}/assign', [HousekeepingBoardController::class, 'assign'])->name('rooms.assign');
            Route::put('/rooms/{room}/priority', [HousekeepingBoardController::class, 'setPriority'])->name('rooms.priority');
            Route::put('/rooms/{room}/dnd', [HousekeepingBoardController::class, 'setDoNotDisturb'])->name('rooms.dnd');
            Route::put('/rooms/{room}/maintenance', [HousekeepingBoardController::class, 'setNeedsMaintenance'])->name('rooms.maintenance');
            Route::put('/rooms/{room}/remark', [HousekeepingBoardController::class, 'setRemark'])->name('rooms.remark');
            Route::post('/rooms/{room}/cleanings/start', [RoomCleaningController::class, 'start'])->name('rooms.cleanings.start');
            Route::post('/rooms/{room}/cleanings/finish', [RoomCleaningController::class, 'finish'])->name('rooms.cleanings.finish');
        });

        Route::middleware('can:'.PermissionEnum::HousekeepingEditTimes->value)->group(function (): void {
            Route::post('/rooms/{room}/cleanings', [RoomCleaningController::class, 'store'])->name('rooms.cleanings.store');
            Route::put('/rooms/{room}/cleanings/{roomCleaning}', [RoomCleaningController::class, 'update'])->name('rooms.cleanings.update');
            Route::delete('/rooms/{room}/cleanings/{roomCleaning}', [RoomCleaningController::class, 'destroy'])->name('rooms.cleanings.destroy');
        });
    });
