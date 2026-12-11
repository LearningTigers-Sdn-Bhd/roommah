<?php

declare(strict_types=1);

use App\Http\Controllers\Notifications\MillionSendWebhookController;
use App\Http\Middleware\VerifyMillionSendSignature;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/millionsend', MillionSendWebhookController::class)
    ->middleware(VerifyMillionSendSignature::class)
    ->name('webhooks.millionsend');
