<?php

declare(strict_types=1);

use App\Http\Controllers\Onboarding\PartnerInvitationController;
use App\Http\Controllers\Onboarding\PartnerPropertiesController;
use App\Http\Middleware\EnsurePartnerAccess;
use Illuminate\Support\Facades\Route;

Route::prefix('/partner-invitations/{token}')->name('partner-invitations.')->middleware('guest')->group(function (): void {
    Route::get('/', [PartnerInvitationController::class, 'show'])->middleware('throttle:30,1,partner-invitation-view')->name('show');
    // Counted apart from the page view, because each refused password also reloads the page.
    Route::post('/', [PartnerInvitationController::class, 'accept'])->middleware('throttle:6,1')->name('accept');
});

Route::prefix('partner')->name('partner.')->middleware(['auth', 'verified', EnsurePartnerAccess::class])->group(function (): void {
    Route::get('/', [PartnerPropertiesController::class, 'index'])->name('index');
    Route::get('/properties/{code}', [PartnerPropertiesController::class, 'show'])->name('properties.show');
});
