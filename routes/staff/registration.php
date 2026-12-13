<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Registration\RegistrationCardController;
use App\Http\Controllers\Registration\RegistrationCardPdfController;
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

Route::prefix('p/{property:code}/reservations/{reservation}')
    ->name('reservations.registration-cards.')
    ->middleware(['auth', 'property.access'])
    ->scopeBindings()
    ->group(function (): void {
        Route::middleware('can:'.PermissionEnum::RegistrationCardSign->value)->group(function (): void {
            Route::get('/registration-cards', [RegistrationCardController::class, 'index'])->name('index');
            Route::post('/unit-guests/{unitGuest}/registration-card/prepare', [RegistrationCardController::class, 'prepare'])->name('prepare');
            Route::get('/unit-guests/{unitGuest}/registration-card', [RegistrationCardController::class, 'show'])->name('show');
            Route::get('/unit-guests/{unitGuest}/registration-card/blank.pdf', [RegistrationCardPdfController::class, 'blank'])->name('blank-pdf');
            Route::put('/registration-cards/{registrationCard}/draft', [RegistrationCardController::class, 'saveDraft'])->name('draft');
            Route::post('/registration-cards/{registrationCard}/sign', [RegistrationCardController::class, 'sign'])->name('sign');
            Route::get('/registration-cards/{registrationCard}/pdf', [RegistrationCardPdfController::class, 'signed'])->name('pdf');
        });

        Route::post('/registration-cards/{registrationCard}/link', [RegistrationCardController::class, 'issueLink'])
            ->middleware('can:'.PermissionEnum::RegistrationCardSendLink->value)
            ->name('link');

        Route::post('/registration-cards/{registrationCard}/void', [RegistrationCardController::class, 'void'])
            ->middleware('can:'.PermissionEnum::RegistrationCardVoid->value)
            ->name('void');
    });
