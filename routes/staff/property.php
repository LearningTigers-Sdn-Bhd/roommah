<?php

declare(strict_types=1);

use App\Http\Controllers\FrontDesk\DashboardController;
use App\Http\Controllers\Property\AgeGroupController;
use App\Http\Controllers\Property\AgentPaymentSettingsController;
use App\Http\Controllers\Property\PrintSettingsController;
use App\Http\Controllers\Property\PropertyAmenityController;
use App\Http\Controllers\Property\PropertyBusinessController;
use App\Http\Controllers\Property\PropertyLogoController;
use App\Http\Controllers\Property\PropertyPhotoController;
use App\Http\Controllers\Property\PropertyProfileController;
use App\Http\Controllers\Property\PropertySettingsController;
use App\Http\Controllers\Property\PropertyStatusController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}')
    ->name('property.')
    ->middleware(['auth', 'property.access', 'can:access-property,property'])
    ->group(function (): void {
        Route::get('/suspended', [PropertyStatusController::class, 'suspended'])->name('suspended');
        Route::get('/not-live', [PropertyStatusController::class, 'notLive'])->name('not-live');

        Route::get('/', [DashboardController::class, 'home'])
            ->middleware('property.live')
            ->name('dashboard');

        Route::get('/logo', [PropertyLogoController::class, 'show'])->name('logo');

        Route::prefix('settings')
            ->name('settings.')
            ->middleware('can:settings.manage')
            ->group(function (): void {
                Route::get('/profile', [PropertyProfileController::class, 'edit'])->name('profile');
                Route::put('/profile', [PropertyProfileController::class, 'update'])->name('profile.update');

                Route::get('/business', [PropertyBusinessController::class, 'edit'])->name('business');
                Route::put('/business', [PropertyBusinessController::class, 'update'])->name('business.update');

                Route::get('/general', [PropertySettingsController::class, 'edit'])->name('general');
                Route::put('/general', [PropertySettingsController::class, 'update'])->name('general.update');

                Route::get('/agent-payments', [AgentPaymentSettingsController::class, 'edit'])->name('agent-payments');
                Route::put('/agent-payments', [AgentPaymentSettingsController::class, 'update'])->name('agent-payments.update');

                Route::get('/printing', [PrintSettingsController::class, 'edit'])->name('printing');
                Route::put('/printing', [PrintSettingsController::class, 'update'])->name('printing.update');

                Route::get('/age-groups', [AgeGroupController::class, 'edit'])->name('age-groups');
                Route::put('/age-groups', [AgeGroupController::class, 'update'])->name('age-groups.update');

                Route::get('/amenities', [PropertyAmenityController::class, 'index'])->name('amenities.index');
                Route::put('/amenities', [PropertyAmenityController::class, 'update'])->name('amenities.update');

                Route::post('/logo', [PropertyLogoController::class, 'store'])->name('logo.store');
                Route::delete('/logo', [PropertyLogoController::class, 'destroy'])->name('logo.destroy');

                Route::get('/photos', [PropertyPhotoController::class, 'index'])->name('photos.index');
                Route::post('/photos', [PropertyPhotoController::class, 'store'])->name('photos.store');
                Route::put('/photos/order', [PropertyPhotoController::class, 'reorder'])->name('photos.reorder');
                Route::get('/photos/{media}', [PropertyPhotoController::class, 'show'])->name('photos.show');
                Route::delete('/photos/{media}', [PropertyPhotoController::class, 'destroy'])->name('photos.destroy');
            });
    });
