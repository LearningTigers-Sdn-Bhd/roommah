<?php

declare(strict_types=1);

use App\Http\Controllers\Onboarding\PartnerInvitationController;
use App\Http\Controllers\Onboarding\PartnerPropertiesController;
use App\Http\Middleware\EnsurePartnerAccess;
use Illuminate\Support\Facades\Route;

Route::prefix('/partner-invitations/{token}')->name('partner-invitations.')->middleware(['guest', 'throttle:6,1'])->group(function (): void {
    Route::get('/', [PartnerInvitationController::class, 'show'])->name('show');
    Route::post('/', [PartnerInvitationController::class, 'accept'])->name('accept');
});

Route::prefix('partner')->name('partner.')->middleware(['auth', 'verified', EnsurePartnerAccess::class])->group(function (): void {
    Route::get('/', [PartnerPropertiesController::class, 'index'])->name('index');
    Route::get('/properties/{code}', [PartnerPropertiesController::class, 'show'])->name('properties.show');
});
