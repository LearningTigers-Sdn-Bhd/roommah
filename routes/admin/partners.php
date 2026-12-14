<?php

declare(strict_types=1);

use App\Http\Controllers\Onboarding\AdminAssignPartnerController;
use App\Http\Controllers\Onboarding\AdminPartnersController;
use Illuminate\Support\Facades\Route;

Route::get('/partners', [AdminPartnersController::class, 'index'])->name('partners.index');
Route::middleware('admin.2fa')->group(function (): void {
    Route::post('/partners/invitations', [AdminPartnersController::class, 'invite'])->name('partners.invite');
    Route::post('/partners/{partner}/resend', [AdminPartnersController::class, 'resend'])->name('partners.resend');
    Route::put('/partners/{partner}/status/{status}', [AdminPartnersController::class, 'status'])->name('partners.status');
    Route::put('/properties/{property}/partner', AdminAssignPartnerController::class)->name('properties.partner.update');
});
