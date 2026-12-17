<?php

declare(strict_types=1);

use App\Http\Controllers\Onboarding\AdminAssignPartnerController;
use App\Http\Controllers\Onboarding\AdminPartnerAccountsController;
use App\Http\Controllers\Onboarding\AdminPartnerPasswordsController;
use App\Http\Controllers\Onboarding\AdminPartnersController;
use Illuminate\Support\Facades\Route;

Route::get('/partners', [AdminPartnersController::class, 'index'])->name('partners.index');
Route::middleware('admin.2fa')->group(function (): void {
    Route::post('/partners', [AdminPartnerAccountsController::class, 'store'])->middleware('throttle:30,1')->name('partners.store');
    Route::prefix('partners/bulk')->name('partners.bulk.')->middleware('throttle:30,1')->group(function (): void {
        Route::get('/', [AdminPartnerAccountsController::class, 'bulk'])->name('create');
        Route::post('/', [AdminPartnerAccountsController::class, 'bulkStore'])->name('store');
        Route::post('import', [AdminPartnerAccountsController::class, 'import'])->name('import');
        Route::get('template', [AdminPartnerAccountsController::class, 'template'])->name('template');
    });
    Route::prefix('partners/temporary-passwords')->name('partners.passwords.')->middleware('throttle:30,1')->group(function (): void {
        Route::post('{partner}/reset', [AdminPartnerPasswordsController::class, 'reset'])->name('reset');
    });
    Route::post('/partners/invitations', [AdminPartnersController::class, 'invite'])->name('partners.invite');
    Route::post('/partners/{partner}/resend', [AdminPartnersController::class, 'resend'])->name('partners.resend');
    Route::put('/partners/{partner}/status/{status}', [AdminPartnersController::class, 'status'])->name('partners.status');
    Route::put('/properties/{property}/partner', AdminAssignPartnerController::class)->name('properties.partner.update');
});
