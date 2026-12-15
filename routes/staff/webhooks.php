<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Webhooks\WebhookDeliveryController;
use App\Http\Controllers\Webhooks\WebhookEndpointController;
use Illuminate\Support\Facades\Route;

Route::prefix('p/{property:code}/settings/webhooks')
    ->name('settings.webhooks.')
    ->middleware(['auth', 'property.access', 'can:'.PermissionEnum::SettingsManage->value])
    ->group(function (): void {
        Route::get('/', [WebhookEndpointController::class, 'index'])->name('index');
        Route::post('/', [WebhookEndpointController::class, 'store'])->name('store');
        Route::put('endpoints/{endpoint}', [WebhookEndpointController::class, 'update'])->where('endpoint', '[1-9][0-9]{0,17}')->name('update');
        Route::post('endpoints/{endpoint}/rotate', [WebhookEndpointController::class, 'rotate'])->where('endpoint', '[1-9][0-9]{0,17}')->name('rotate');
        Route::post('endpoints/{endpoint}/test', [WebhookEndpointController::class, 'test'])->where('endpoint', '[1-9][0-9]{0,17}')->name('test');
        Route::get('deliveries', [WebhookDeliveryController::class, 'index'])->name('deliveries.index');
        Route::get('deliveries/{delivery}', [WebhookDeliveryController::class, 'show'])->where('delivery', '[1-9][0-9]{0,17}')->name('deliveries.show');
        Route::post('deliveries/{delivery}/retry', [WebhookDeliveryController::class, 'retry'])->where('delivery', '[1-9][0-9]{0,17}')->name('deliveries.retry');
    });
