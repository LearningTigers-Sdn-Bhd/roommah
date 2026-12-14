<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Ai\QuoteCheckoutController;
use Illuminate\Support\Facades\Route;

Route::get('booking/v1/properties/{code}/quotes/{token}', QuoteCheckoutController::class)
    ->where('token', '[A-Za-z0-9]{64}')
    ->middleware(['api.token:booking:checkout', 'throttle:api-token', 'api.booking.reach'])
    ->name('api.booking.v1.quotes.show');
