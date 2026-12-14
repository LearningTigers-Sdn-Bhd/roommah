<?php

declare(strict_types=1);

use App\Http\Controllers\Onboarding\SupportAccessController;
use Illuminate\Support\Facades\Route;

Route::prefix('support/access')->name('support.access.')->middleware(['auth', 'verified'])->group(function (): void {
    Route::post('/end', [SupportAccessController::class, 'end'])->name('end');
    Route::get('/{property:code}', [SupportAccessController::class, 'show'])->name('show');
    Route::post('/{property:code}', [SupportAccessController::class, 'start'])->middleware('throttle:6,1')->name('start');
});
