<?php

declare(strict_types=1);

use App\Http\Controllers\Channels\AdminOtaChannelController;
use Illuminate\Support\Facades\Route;

Route::get('/channels', [AdminOtaChannelController::class, 'index'])->name('channels.index');
Route::post('/channels', [AdminOtaChannelController::class, 'store'])->middleware('admin.2fa')->name('channels.store');
Route::put('/channels/order', [AdminOtaChannelController::class, 'reorder'])->middleware('admin.2fa')->name('channels.reorder');
Route::put('/channels/{ota}', [AdminOtaChannelController::class, 'update'])->middleware('admin.2fa')->name('channels.update');
Route::put('/channels/{ota}/active', [AdminOtaChannelController::class, 'active'])->middleware('admin.2fa')->name('channels.active.update');
