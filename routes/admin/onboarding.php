<?php

declare(strict_types=1);

use App\Http\Controllers\Onboarding\AdminGoLiveReviewController;
use Illuminate\Support\Facades\Route;

Route::prefix('properties/{property}/go-live')->name('properties.go-live.')->group(function (): void {
    Route::get('/', [AdminGoLiveReviewController::class, 'show'])->name('review');
    Route::middleware('admin.2fa')->group(function (): void {
        Route::post('/approve', [AdminGoLiveReviewController::class, 'approve'])->name('approve');
        Route::post('/reject', [AdminGoLiveReviewController::class, 'reject'])->name('reject');
    });
});
