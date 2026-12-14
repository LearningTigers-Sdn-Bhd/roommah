<?php

declare(strict_types=1);

use App\Http\Controllers\BookingEngine\CurlecReturnController;
use App\Http\Controllers\BookingEngine\CurlecWebhookController;
use App\Http\Controllers\Notifications\MillionSendWebhookController;
use App\Http\Controllers\Webhooks\ChannexWebhookController;
use App\Http\Middleware\VerifyChannexSignature;
use App\Http\Middleware\VerifyCurlecSignature;
use App\Http\Middleware\VerifyMillionSendSignature;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/millionsend', MillionSendWebhookController::class)
    ->middleware(VerifyMillionSendSignature::class)
    ->name('webhooks.millionsend');

Route::post('/webhooks/channex', ChannexWebhookController::class)
    ->middleware(VerifyChannexSignature::class)
    ->name('webhooks.channex');

Route::post('/webhooks/curlec', CurlecWebhookController::class)
    ->middleware(VerifyCurlecSignature::class)
    ->defaults('paymentMode', 'live')
    ->name('webhooks.curlec');

Route::post('/webhooks/curlec/test', CurlecWebhookController::class)
    ->middleware(VerifyCurlecSignature::class)
    ->defaults('paymentMode', 'test')
    ->name('webhooks.curlec.test');

Route::match(['get', 'post'], '/webhooks/curlec/return/{token}', CurlecReturnController::class)
    ->name('webhooks.curlec.return');
