<?php

declare(strict_types=1);

use App\Http\Controllers\Channels\AdminChannelConnectionController;
use App\Http\Controllers\Channels\AdminChannelController;
use App\Http\Controllers\Channels\AdminChannelFeatureController;
use App\Http\Controllers\Channels\AdminChannelLifecycleController;
use App\Http\Controllers\Channels\AdminChannelOperationsController;
use App\Http\Controllers\Channels\AdminChannelRemovalController;
use Illuminate\Support\Facades\Route;

Route::post('properties/{property}/channels/feature', AdminChannelFeatureController::class)
    ->middleware('admin.2fa')
    ->name('properties.channels.feature');

Route::prefix('properties/{property}/channels')
    ->name('properties.channels.')
    ->middleware('channels')
    ->group(function (): void {
        Route::get('/', [AdminChannelController::class, 'show'])->name('show');
        Route::get('certification', [AdminChannelController::class, 'certification'])->name('certification');
        Route::post('sync', [AdminChannelController::class, 'sync'])->middleware('admin.2fa')->name('sync');
        Route::post('full-refresh', [AdminChannelController::class, 'fullRefresh'])->middleware('admin.2fa')->name('full-refresh');

        Route::post('revisions/{revision}/retry', [AdminChannelOperationsController::class, 'retryRevision'])
            ->middleware('admin.2fa')
            ->name('revisions.retry');
        Route::post('alerts/{alert}/resolve', [AdminChannelOperationsController::class, 'resolveAlert'])
            ->middleware('admin.2fa')
            ->name('alerts.resolve');
        Route::post('connections/{connection}/import-bookings', [AdminChannelOperationsController::class, 'importBookings'])
            ->middleware('admin.2fa')
            ->name('import-bookings');

        Route::get('otas/{ota}/connect', [AdminChannelConnectionController::class, 'create'])->name('connect');
        Route::post('otas/{ota}/test', [AdminChannelConnectionController::class, 'test'])->middleware('admin.2fa')->name('connect.test');
        Route::post('otas/{ota}/connect', [AdminChannelConnectionController::class, 'store'])->middleware('admin.2fa')->name('connect.store');

        Route::get('connections/{connection}/map', [AdminChannelConnectionController::class, 'mapping'])->name('mapping');
        Route::post('connections/{connection}/map', [AdminChannelConnectionController::class, 'saveMapping'])->middleware('admin.2fa')->name('mapping.save');

        Route::post('connections/{connection}/activate', [AdminChannelLifecycleController::class, 'activate'])->middleware('admin.2fa')->name('activate');
        Route::post('connections/{connection}/pause', [AdminChannelLifecycleController::class, 'pause'])->middleware('admin.2fa')->name('pause');
        Route::post('connections/{connection}/disconnect', [AdminChannelLifecycleController::class, 'disconnect'])->middleware('admin.2fa')->name('disconnect');
        Route::post('connections/{connection}/unmapped-rate-plan', [AdminChannelLifecycleController::class, 'unmappedRatePlan'])->middleware('admin.2fa')->name('unmapped-rate-plan');

        Route::post('connections/{connection}/rate-plans/{ratePlanMapping}/remove', [AdminChannelRemovalController::class, 'ratePlan'])->middleware('admin.2fa')->name('rate-plans.remove');
        Route::post('connections/{connection}/room-types/{roomTypeMapping}/remove', [AdminChannelRemovalController::class, 'roomType'])->middleware('admin.2fa')->name('room-types.remove');
        Route::post('connections/{connection}/room-types/{roomTypeMapping}/rate-plans/remove', [AdminChannelRemovalController::class, 'roomTypeRatePlans'])->middleware('admin.2fa')->name('room-types.rate-plans.remove');
    });
