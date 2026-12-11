<?php

declare(strict_types=1);

use App\Http\Controllers\Staff\AcceptInvitationController;
use App\Http\Controllers\Staff\RoleController;
use App\Http\Controllers\Staff\StaffAccessController;
use App\Http\Controllers\Staff\StaffController;
use App\Http\Controllers\Staff\StaffInvitationController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/invitations/{token}', [AcceptInvitationController::class, 'show'])
        ->name('invitations.show');

    Route::post('/invitations/{token}', [AcceptInvitationController::class, 'accept'])
        ->middleware('throttle:6,1')
        ->name('invitations.accept');
});

Route::prefix('p/{property:code}')
    ->name('property.')
    ->middleware(['auth', 'property.access'])
    ->group(function (): void {
        Route::prefix('settings/roles')
            ->name('settings.roles.')
            ->middleware('can:roles.manage')
            ->group(function (): void {
                Route::get('/', [RoleController::class, 'index'])->name('index');
                Route::post('/', [RoleController::class, 'store'])->name('store');
                Route::put('/', [RoleController::class, 'update'])->name('update');
            });

        Route::prefix('settings/staff')
            ->name('settings.staff.')
            ->group(function (): void {
                Route::middleware('can:staff.view')->group(function (): void {
                    Route::get('/', [StaffController::class, 'index'])->name('index');
                    Route::get('/deactivated', [StaffController::class, 'deactivated'])->name('deactivated');
                    Route::get('/invited', [StaffController::class, 'invited'])->name('invited');
                });

                Route::middleware('can:staff.manage')->group(function (): void {
                    Route::post('/access', [StaffAccessController::class, 'store'])->name('access.store');
                    Route::put('/{user}/role', [StaffController::class, 'assignRole'])->name('role.update');
                    Route::post('/{user}/deactivate', [StaffController::class, 'deactivate'])->name('deactivate');
                    Route::post('/{user}/reactivate', [StaffController::class, 'reactivate'])->name('reactivate');

                    Route::post('/invitations', [StaffInvitationController::class, 'store'])->name('invitations.store');
                    Route::post('/invitations/bulk', [StaffInvitationController::class, 'bulkStore'])->name('invitations.bulk');

                    Route::scopeBindings()->group(function (): void {
                        Route::post('/invitations/{staffInvitation}/resend', [StaffInvitationController::class, 'resend'])
                            ->name('invitations.resend');
                        Route::delete('/invitations/{staffInvitation}', [StaffInvitationController::class, 'destroy'])
                            ->name('invitations.destroy');
                    });
                });
            });
    });
