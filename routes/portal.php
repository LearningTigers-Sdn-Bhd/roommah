<?php

declare(strict_types=1);

use App\Http\Controllers\Portal\PortalBookingController;
use App\Http\Controllers\Portal\PortalDashboardController;
use App\Http\Controllers\Portal\PortalDocumentController;
use App\Http\Controllers\Portal\PortalInvitationController;
use App\Http\Controllers\Portal\PortalPaymentProofController;
use App\Http\Controllers\Portal\PortalPropertyController;
use App\Http\Controllers\Portal\PortalQuoteController;
use App\Http\Controllers\Portal\PortalStatementController;
use App\Http\Middleware\EnsureCompanyUser;
use App\Http\Middleware\EnsurePortalAccess;
use Illuminate\Support\Facades\Route;

// Reached from the invitation email, often before the login has a password.
Route::prefix('portal/invitations/{token}')
    ->name('portal.invitations.')
    ->middleware('throttle:12,1')
    ->group(function (): void {
        Route::get('/', [PortalInvitationController::class, 'show'])->name('show');
        Route::post('accept', [PortalInvitationController::class, 'accept'])->name('accept');
        Route::post('decline', [PortalInvitationController::class, 'decline'])->name('decline');
    });

Route::prefix('portal')
    ->name('portal.')
    ->middleware(['auth', EnsureCompanyUser::class])
    ->group(function (): void {
        Route::get('/', [PortalDashboardController::class, 'index'])->name('dashboard');
        Route::get('properties', [PortalDashboardController::class, 'properties'])->name('properties');

        Route::prefix('{property:code}')
            ->middleware(EnsurePortalAccess::class)
            ->group(function (): void {
                Route::get('/', [PortalPropertyController::class, 'show'])->name('property');

                Route::get('bookings', [PortalBookingController::class, 'index'])->name('bookings.index');
                Route::get('bookings/new', [PortalBookingController::class, 'create'])->name('bookings.create');
                Route::post('bookings', [PortalBookingController::class, 'store'])->name('bookings.store');
                Route::post('bookings/quote', PortalQuoteController::class)->name('bookings.quote');
                Route::get('bookings/{reservation}/confirmation.pdf', [PortalDocumentController::class, 'confirmation'])->name('bookings.confirmation');
                Route::get('bookings/{reservation}', [PortalBookingController::class, 'show'])->name('bookings.show');
                Route::post('bookings/{reservation}/cancel', [PortalBookingController::class, 'cancel'])->name('bookings.cancel');
                Route::post('bookings/{reservation}/request-cancellation', [PortalBookingController::class, 'requestCancellation'])->name('bookings.request-cancellation');

                Route::get('statements', [PortalStatementController::class, 'show'])->name('statements');
                Route::get('statements.pdf', [PortalDocumentController::class, 'statement'])->name('statements.pdf');
                Route::get('invoices/{invoice}/pdf', [PortalDocumentController::class, 'invoice'])->name('invoices.pdf');
                Route::get('payments/{payment}/receipt.pdf', [PortalDocumentController::class, 'receipt'])->name('payments.receipt');
                Route::post('payment-proofs', [PortalPaymentProofController::class, 'store'])->name('payment-proofs.store');
                Route::get('payment-proofs/{proof}/file', [PortalPaymentProofController::class, 'file'])->name('payment-proofs.file');
            });
    });
