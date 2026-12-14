<?php

declare(strict_types=1);

use App\Http\Controllers\Owners\OwnerBookingController;
use App\Http\Controllers\Owners\OwnerCalendarController;
use App\Http\Controllers\Owners\OwnerController;
use App\Http\Controllers\Owners\OwnerInvitationController;
use App\Http\Controllers\Owners\OwnerLinkController;
use App\Http\Controllers\Owners\OwnerPortalStatementController;
use App\Http\Controllers\Owners\OwnerSummaryController;
use App\Services\Owners\OwnerStatementMonth;
use Illuminate\Support\Facades\Route;

// Choosing a password from an invitation link. Public, throttled, and the token is single use.
Route::prefix('owner/invitations')->name('owner.invitations.')->middleware(['guest', 'throttle:10,1'])->group(function (): void {
    Route::get('{token}', [OwnerInvitationController::class, 'show'])->where('token', '[A-Za-z0-9]{20,100}')->name('show');
    Route::post('{token}', [OwnerInvitationController::class, 'accept'])->where('token', '[A-Za-z0-9]{20,100}')->name('accept');
});

Route::prefix('owner')->name('owner.')->middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/', [OwnerController::class, 'index'])->name('index');
    Route::post('links/{link}/accept', [OwnerLinkController::class, 'accept'])->middleware('throttle:20,1')->name('links.accept');
    Route::post('links/{link}/decline', [OwnerLinkController::class, 'decline'])->middleware('throttle:20,1')->name('links.decline');

    Route::prefix('{property:code}')->middleware('unit-owner')->where(['property' => '[A-Za-z]{2}[0-9]{4,}'])->group(function (): void {
        Route::get('/', [OwnerController::class, 'show'])->name('show');
        Route::get('calendar', [OwnerCalendarController::class, 'show'])->name('calendar');
        Route::get('bookings', [OwnerBookingController::class, 'index'])->name('bookings');
        Route::get('summary', [OwnerSummaryController::class, 'show'])->name('summary');
        Route::get('statements', [OwnerPortalStatementController::class, 'index'])->name('statements');
        Route::get('forecast', [OwnerPortalStatementController::class, 'forecast'])->name('forecast');
        Route::get('statements/{month}', [OwnerPortalStatementController::class, 'show'])->where('month', OwnerStatementMonth::PATTERN)->name('statements.show');
        Route::get('statements/{month}/pdf', [OwnerPortalStatementController::class, 'pdf'])->where('month', OwnerStatementMonth::PATTERN)->name('statements.pdf');
    });
});
