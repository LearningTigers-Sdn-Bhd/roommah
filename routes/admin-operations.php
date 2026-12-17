<?php

declare(strict_types=1);

use App\Http\Controllers\BookingEngine\AdminNearbyPlaceController;
use App\Http\Controllers\Onboarding\AdminSignInLogController;
use App\Http\Controllers\Webhooks\AdminWebhookController;
use App\Http\Controllers\Webhooks\AdminWebhookEndpointController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'can:admin'])
    ->group(function (): void {
        Route::get('/sign-in-log', AdminSignInLogController::class)->name('sign-in-log.index');

        Route::get('/nearby-places', [AdminNearbyPlaceController::class, 'index'])->name('nearby-places.index');
        Route::middleware('admin.2fa')->prefix('nearby-places')->name('nearby-places.')->group(function (): void {
            Route::post('/', [AdminNearbyPlaceController::class, 'store'])->name('store');
            Route::put('{nearbyPlace}', [AdminNearbyPlaceController::class, 'update'])->where('nearbyPlace', '[1-9][0-9]{0,17}')->name('update');
            Route::put('{nearbyPlace}/approve', [AdminNearbyPlaceController::class, 'approve'])->where('nearbyPlace', '[1-9][0-9]{0,17}')->name('approve');
            Route::put('{nearbyPlace}/reject', [AdminNearbyPlaceController::class, 'reject'])->where('nearbyPlace', '[1-9][0-9]{0,17}')->name('reject');
        });

        Route::get('/webhooks', [AdminWebhookController::class, 'index'])->name('webhooks.index');
        Route::get('/webhooks/deliveries', [AdminWebhookController::class, 'deliveries'])->name('webhooks.deliveries');
        Route::get('/webhooks/{webhookEndpoint}', [AdminWebhookEndpointController::class, 'show'])->where('webhookEndpoint', '[1-9][0-9]{0,17}')->name('webhooks.show');
        Route::middleware('admin.2fa')->prefix('webhooks')->name('webhooks.')->group(function (): void {
            Route::post('endpoints', [AdminWebhookEndpointController::class, 'store'])->name('store');
            Route::put('endpoints/{webhookEndpoint}', [AdminWebhookEndpointController::class, 'update'])->where('webhookEndpoint', '[1-9][0-9]{0,17}')->name('update');
            Route::delete('endpoints/{webhookEndpoint}', [AdminWebhookEndpointController::class, 'destroy'])->where('webhookEndpoint', '[1-9][0-9]{0,17}')->name('destroy');
            Route::post('endpoints/{webhookEndpoint}/rotate-secret', [AdminWebhookEndpointController::class, 'rotate'])->where('webhookEndpoint', '[1-9][0-9]{0,17}')->name('rotate-secret');
            Route::put('endpoints/{webhookEndpoint}/active', [AdminWebhookController::class, 'active'])->where('webhookEndpoint', '[1-9][0-9]{0,17}')->name('active.update');
            Route::post('endpoints/{webhookEndpoint}/test', [AdminWebhookController::class, 'test'])->where('webhookEndpoint', '[1-9][0-9]{0,17}')->name('test');
            Route::post('deliveries/{webhookDelivery}/retry', [AdminWebhookController::class, 'retry'])->where('webhookDelivery', '[1-9][0-9]{0,17}')->name('deliveries.retry');
        });
    });
