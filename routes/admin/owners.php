<?php

declare(strict_types=1);

use App\Http\Controllers\Owners\AdminUnitOwnersFeatureController;
use Illuminate\Support\Facades\Route;

Route::post('properties/{property}/unit-owners/feature', AdminUnitOwnersFeatureController::class)
    ->middleware('admin.2fa')
    ->name('properties.unit-owners.feature');
