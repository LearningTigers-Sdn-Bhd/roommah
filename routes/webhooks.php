<?php

declare(strict_types=1);

use App\Http\Controllers\Notifications\MillionSendWebhookController;
use App\Http\Controllers\Webhooks\ChannexWebhookController;
use App\Http\Middleware\VerifyChannexSignature;
use App\Http\Middleware\VerifyMillionSendSignature;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/millionsend', MillionSendWebhookController::class)
    ->middleware(VerifyMillionSendSignature::class)
    ->name('webhooks.millionsend');

Route::post('/webhooks/channex', ChannexWebhookController::class)
    ->middleware(VerifyChannexSignature::class)
    ->name('webhooks.channex');
