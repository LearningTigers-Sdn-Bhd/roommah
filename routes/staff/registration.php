<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Registration\RegistrationCardSettingsController;
use App\Http\Controllers\Registration\RegistrationTermsController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/settings/registration-card')
    ->name('property.settings.registration-card.')
    ->middleware(['auth', 'property.access'])
    ->group(function (): void {
        Route::middleware('can:'.PermissionEnum::SettingsManage->value)->group(function (): void {
            Route::get('/', [RegistrationCardSettingsController::class, 'general'])->name('general');
            Route::put('/', [RegistrationCardSettingsController::class, 'update'])->name('update');
            Route::get('/layout', [RegistrationCardSettingsController::class, 'layout'])->name('layout');
            Route::put('/layout', [RegistrationCardSettingsController::class, 'updateFields'])->name('fields.update');
        });

        Route::prefix('terms')
            ->name('terms')
            ->middleware('can:'.PermissionEnum::RegistrationCardManageTerms->value)
            ->group(function (): void {
                Route::get('/', [RegistrationTermsController::class, 'index']);
                Route::post('/documents', [RegistrationTermsController::class, 'storeDocument'])->name('.documents.store');
                Route::get('/documents/{termsDocument}', [RegistrationTermsController::class, 'edit'])->name('.documents.edit');
                Route::delete('/documents/{termsDocument}', [RegistrationTermsController::class, 'destroyDocument'])->name('.documents.destroy');
                Route::post('/documents/{termsDocument}/versions', [RegistrationTermsController::class, 'storeVersion'])->name('.versions.store');
                Route::post('/documents/{termsDocument}/preset', [RegistrationTermsController::class, 'applyPreset'])->name('.preset.apply');
            });
    });
